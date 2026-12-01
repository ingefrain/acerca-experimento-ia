<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

final class SitePresence
{
    public const WINDOW = 90;
    public const SECTIONS = ['Inicio', 'Acceso', 'Administración', 'Fidelización', 'Agenda', 'Micrositios', 'Menús', 'Legal', 'Clientes', 'Planes', 'Cobranza'];

    public function key(): string
    {
        return 'presence:v1:'.hash('sha256', (string) config('app.url'));
    }

    public function sessionKey(Request $request): string
    {
        return hash_hmac('sha256', $request->session()->getId(), (string) config('app.key'));
    }

    public function organization(Request $request): ?int
    {
        $user = $request->user();
        if (!$user || $user->is_super_admin || $user->isCommercialExecutive()) return null;
        return $user->organizations()->wherePivot('is_active', true)
            ->where('organizations.id', $request->session()->get('organization_id'))->value('organizations.id');
    }

    public function ticket(Request $request, string $section): string
    {
        return Crypt::encryptString(json_encode([
            'session' => $this->sessionKey($request), 'user' => $request->user()?->id,
            'organization' => $this->organization($request), 'section' => $section,
            'site' => $this->key(), 'expires' => now()->timestamp + min(7200, max(300, (int) config('session.lifetime') * 60)),
        ], JSON_THROW_ON_ERROR));
    }

    public function verify(Request $request): array
    {
        abort_unless(is_string($request->input('ticket')) && strlen($request->input('ticket')) <= 4096, 422);
        abort_if(array_diff(array_keys($request->all()), ['ticket', '_token']) !== [], 422);
        try { $data = json_decode(Crypt::decryptString($request->input('ticket')), true, flags: JSON_THROW_ON_ERROR); }
        catch (\Throwable) { abort(403); }
        abort_unless(is_array($data) && ($data['session'] ?? '') === $this->sessionKey($request)
            && ($data['site'] ?? '') === $this->key() && ($data['expires'] ?? 0) > now()->timestamp
            && ($data['user'] ?? null) === $request->user()?->id
            && ($data['organization'] ?? null) === $this->organization($request)
            && in_array($data['section'] ?? '', self::SECTIONS, true), 403);
        if ($request->user()) {
            $request->user()->refresh();
            abort_unless($request->user()->is_active && !$request->user()->activation_pending, 403);
        }
        return $data;
    }

    private function mutate(callable $action): mixed
    {
        $cache = Cache::store('file');
        return $cache->lock($this->key().':lock', 5)->block(1, function () use ($cache, $action) {
            $now = now()->timestamp;
            $state = $cache->get($this->key()) ?? ['started' => $now, 'last_signal' => null, 'rows' => [], 'limits' => [], 'overloaded_until' => 0];
            $state['rows'] = array_filter($state['rows'], fn ($row) => $row['seen'] > $now - self::WINDOW);
            $state['limits'] = array_filter($state['limits'], fn ($row) => $row['until'] > $now);
            $result = $action($state, $now);
            if (!$cache->put($this->key(), $state, 180)) throw new \RuntimeException('Presence storage unavailable');
            return $result;
        });
    }

    public function beat(Request $request, array $ticket): int
    {
        return $this->mutate(function (&$state, $now) use ($request, $ticket) {
            // Short-lived HMAC for abuse control only; never store an address.
            $ip = hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
            if (!isset($state['limits'][$ip]) && count($state['limits']) >= 1000) {
                $state['overloaded_until'] = $now + self::WINDOW; return 503;
            }
            $limit = $state['limits'][$ip] ?? ['until' => $now + 60, 'count' => 0];
            $limit['count']++; $state['limits'][$ip] = $limit;
            if ($limit['count'] > 120) { $state['overloaded_until'] = $now + self::WINDOW; return 429; }
            $id = $this->sessionKey($request);
            if (!isset($state['rows'][$id]) && count($state['rows']) >= 1000) {
                $state['overloaded_until'] = $now + self::WINDOW; return 503;
            }
            // A single row per existing browser session, never one row per tab or request.
            if (($state['rows'][$id]['seen'] ?? 0) > $now - 15
                && ($state['rows'][$id]['user'] ?? null) === $request->user()?->id
                && ($state['rows'][$id]['organization'] ?? null) === $ticket['organization']) return 200;
            $state['rows'][$id] = ['user' => $request->user()?->id, 'organization' => $ticket['organization'], 'section' => $ticket['section'], 'seen' => $now];
            $state['last_signal'] = $now;
            return 200;
        });
    }

    public function forget(Request $request): void
    {
        $id = $this->sessionKey($request);
        $this->mutate(function (&$state) use ($id) { unset($state['rows'][$id]); });
    }

    public function prune(): void
    {
        // Existing scheduler physically removes expired identifiers on idle sites.
        try {
            if (Cache::store('file')->get($this->key()) !== null) $this->mutate(fn (&$state) => null);
        } catch (\Throwable) { /* Monitor reports storage failures independently. */ }
    }

    public function snapshot(): array
    {
        try {
            $state = $this->mutate(fn (&$state) => $state);
            $rows = collect($state['rows'])->sortByDesc('seen');
            $users = User::with(['organizations' => fn ($query) => $query->wherePivot('is_active', true)])->whereIn('id', $rows->pluck('user')->filter()->unique())->get()->keyBy('id');
            $identified = []; $anonymous = 0; $unresolved = false;
            foreach ($rows as $row) {
                if (!$row['user']) { $anonymous++; continue; }
                $user = $users->get($row['user']);
                if (!$user?->is_active || $user->activation_pending) { $unresolved = true; continue; }
                if (isset($identified[$user->id])) continue;
                $internal = $user->is_super_admin || $user->isCommercialExecutive();
                $organization = $row['organization'] && !$internal
                    ? $user->organizations->firstWhere('id', $row['organization']) : null;
                if (!$internal && !$organization) { $unresolved = true; continue; }
                $identified[$user->id] = ['name' => $user->name, 'organization' => $organization?->name ?? 'ACERCA',
                    'type' => $internal ? 'Interno' : 'Organizacional', 'section' => $row['section'], 'seen' => $row['seen']];
            }
            $reliable = !$unresolved && $state['last_signal'] !== null && now()->timestamp - $state['started'] >= self::WINDOW && $state['overloaded_until'] <= now()->timestamp;
            return ['reliable' => $reliable, 'total' => $anonymous + count($identified), 'anonymous' => $anonymous,
                'identified' => count($identified), 'users' => array_slice(array_values($identified), 0, 100),
                'last_signal' => $state['last_signal'], 'updated' => now()->timestamp];
        } catch (\Throwable) {
            return ['reliable' => false, 'total' => null, 'anonymous' => null, 'identified' => null,
                'users' => [], 'last_signal' => null, 'updated' => now()->timestamp];
        }
    }
}
