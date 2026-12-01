<?php

namespace App\Http\Controllers;

use App\Models\SellerCard;
use App\Services\SellerCardDestination;
use App\Services\SmartLinkQrService;
use Illuminate\Validation\ValidationException;

class SellerCardRedirectController extends Controller
{
    public function __invoke(string $code, SellerCardDestination $dest, SmartLinkQrService $qr)
    {
        $card = SellerCard::where('code', $code)->firstOrFail();
        $headers = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];

        if ($card->target_type) {
            try {
                $target = $dest->forCard($card);
            } catch (ValidationException) {
                return response('Este servicio no está disponible temporalmente.', 503, $headers);
            }

            return redirect()->to($target['url'], 302)->withHeaders($headers);
        }

        $qrImage = 'data:image/png;base64,'.base64_encode(
            $qr->png(route('cards.public', $card->code), forPrint: true)
        );

        return response()
            ->view('cards.public', [
                'card' => $card,
                'qrImage' => $qrImage,
            ])
            ->withHeaders($headers);
    }
}
