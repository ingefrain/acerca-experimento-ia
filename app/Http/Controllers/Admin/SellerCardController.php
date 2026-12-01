<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\SellerCard;
use App\Models\SellerCardBatch;
use App\Models\User;
use App\Services\CommercialAcquisition;
use App\Services\SellerCardDestination;
use App\Services\SmartLinkQrService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SellerCardController extends Controller
{
    private function access(Request $r): void
    {
        abort_unless($r->user()->is_active && ! $r->user()->activation_pending && ($r->user()->is_super_admin || $r->user()->isCommercialExecutive()), 403);
    }

    private function card(Request $r, SellerCard $card): void
    {
        $this->access($r);
        abort_unless($r->user()->is_super_admin || $card->batch->seller_id === $r->user()->id, 403);
    }

    public function index(Request $r)
    {
        $this->access($r);
        $data = $r->validate(['q' => 'nullable|string|max:40', 'state' => 'nullable|in:free,assigned,all', 'batch' => 'nullable|integer', 'seller' => 'nullable|integer']);
        $admin = $r->user()->is_super_admin;
        $batches = SellerCardBatch::with('seller');
        $q = SellerCard::with('organization', 'batch.seller');
        if (! $admin) {
            $q->whereHas('batch', fn ($q) => $q->where('seller_id', $r->user()->id));
            $batches->where('seller_id', $r->user()->id);
        } elseif ($data['seller'] ?? null) {
            $q->whereHas('batch', fn ($q) => $q->where('seller_id', $data['seller']));
            $batches->where('seller_id', $data['seller']);
        }
        if (filled($data['q'] ?? null)) {
            $q->where('folio', strtoupper(trim($data['q'])));
        }
        if ($data['batch'] ?? null) {
            $q->where('batch_id', $data['batch']);
        }
        $counts = ['total' => (clone $q)->count(), 'free' => (clone $q)->whereNull('target_type')->count(), 'assigned' => (clone $q)->whereNotNull('target_type')->count()];
        // A folio search always finds both free and assigned cards.
        $state = filled($data['q'] ?? null) ? 'all' : ($data['state'] ?? ($admin ? 'all' : 'free'));
        if ($state === 'free') {
            $q->whereNull('target_type');
        } elseif ($state === 'assigned') {
            $q->whereNotNull('target_type');
        }

        return view('admin.cards.index', [
            'cards' => $q->orderBy('id')->paginate(30)->withQueryString(),
            'batches' => $batches->latest()->get(),
            'sellers' => $admin ? app(CommercialAcquisition::class)->sellers() : collect(),
            'counts' => $counts, 'state' => $state,
        ]);
    }

    public function batch(Request $r)
    {
        $this->access($r);
        abort_unless($r->user()->is_super_admin, 403);
        $d = $r->validate(['name' => 'required|string|max:100', 'seller_id' => 'required|integer', 'quantity' => 'required|integer|min:1|max:500']);
        $batch = DB::transaction(function () use ($d, $r) {
            User::whereKey($d['seller_id'])->where('internal_role', 'commercial_executive')->where('is_super_admin', false)->where('is_active', true)->where('activation_pending', false)->lockForUpdate()->firstOrFail();
            $b = SellerCardBatch::create(['name' => $d['name'], 'seller_id' => $d['seller_id'], 'created_by' => $r->user()->id]);
            for ($i = 1; $i <= $d['quantity']; $i++) {
                $b->cards()->create(['folio' => sprintf('T%05d-%03d', $b->id, $i), 'code' => bin2hex(random_bytes(24))]);
            }

            return $b;
        });

        return redirect()->route('admin.cards.index', ['batch' => $batch->id, 'state' => 'all'])->with('status', 'Lote creado y entregado al vendedor.');
    }

    public function show(Request $r, SellerCard $card)
    {
        $this->card($r, $card);
        $current = null;
        if ($card->target_type) {
            try {
                $current = app(SellerCardDestination::class)->forCard($card);
            } catch (ValidationException) {
            }
        }


        return view('admin.cards.show', compact('card', 'current'));
    }

    public function preview(Request $r, SellerCard $card, SellerCardDestination $dest)
    {
        $this->card($r, $card);
        $d = $r->validate(['destination' => 'required|string|max:2048', 'revision' => 'required|integer|min:0', 'organization_id' => 'prohibited']);
        abort_if($card->revision !== intval($d['revision']), 409, 'La tarjeta cambió. Vuelve a abrirla.');
        $target = $dest->parse($d['destination']);
        $current = null;
        if ($card->target_type) {
            try {
                $current = $dest->forCard($card);
            } catch (ValidationException) {
            }
        }

        return view('admin.cards.confirm', compact('card', 'target', 'current'));
    }

    public function assign(Request $r, SellerCard $card, SellerCardDestination $dest)
    {
        $this->card($r, $card);
        $d = $r->validate(['destination' => 'required|string|max:2048', 'revision' => 'required|integer|min:0', 'organization_id' => 'prohibited', 'confirm' => 'required|accepted']);
        DB::transaction(function () use ($r, $card, $d, $dest) {
            $locked = SellerCard::whereKey($card->id)->lockForUpdate()->firstOrFail();
            $this->card($r, $locked);
            abort_if($locked->revision !== intval($d['revision']), 409, 'La tarjeta cambió. Vuelve a abrirla.');
            $target = $dest->parse($d['destination']);
            $before = $locked->only(['organization_id', 'target_type', 'target_id', 'destination_url']);
            $after = ['organization_id' => $target['organization_id'], 'target_type' => $target['type'], 'target_id' => $target['id'], 'destination_url' => $target['type'] === 'external' ? $target['url'] : null];
            $locked->fill($after);
            $locked->revision++;
            $locked->save();
            DB::table('seller_card_changes')->insert(['card_id' => $locked->id, 'actor_id' => $r->user()->id, 'before' => json_encode($before), 'after' => json_encode($after), 'created_at' => now(), 'updated_at' => now()]);
        });

        if ($r->expectsJson()) {
            return response()->json(['saved' => true]);
        }

        return redirect()->route('admin.cards.show', $card)->with('status', 'Asociación guardada.');
    }

    public function qr(Request $r, SellerCard $card)
    {
        $this->card($r, $card);

        return response(app(SmartLinkQrService::class)->png(route('cards.public', $card->code), forPrint: true), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'Content-Disposition' => 'attachment; filename="'.$card->folio.'.png"']);
    }

    public function export(Request $r, SellerCardBatch $batch)
    {
        $this->access($r);
        abort_unless($r->user()->is_super_admin, 403);
        $out = fopen('php://temp', 'w+');
        fputcsv($out, ['Folio', 'URL NFC y QR']);
        foreach ($batch->cards()->orderBy('id')->cursor() as $c) {
            fputcsv($out, [$c->folio, route('cards.public', $c->code)]);
        }rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="tarjetas-lote-'.$batch->id.'.csv"', 'Cache-Control' => 'private, no-store']);
    }
}
