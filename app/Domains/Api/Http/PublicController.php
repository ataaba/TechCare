<?php

namespace App\Domains\Api\Http;

use App\Domains\Api\ClientToken;
use App\Domains\Tickets\Actions\ClientOtp;
use App\Domains\Tickets\Actions\CreateRequest;
use App\Domains\Tickets\Http\RequestRules;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Sans compte : l'entreprise vient du slug de l'adresse. */
class PublicController extends Controller
{
    public function store(Request $request, CreateRequest $create): JsonResponse
    {
        // Champ piège invisible : un robot le remplit.
        $request->validate(['website' => ['prohibited']]);
        $ticket = $create->handle($request->validate(RequestRules::all()));

        return response()->json([...$this->access($ticket), 'reference' => $ticket->reference, 'status' => $ticket->status->value], 201);
    }

    /** Envoie un code à l'adresse du dossier. Même réponse qu'il existe ou non. */
    public function code(Request $request, ClientOtp $otp): JsonResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:30'], 'phone' => ['required', 'string', 'max:25']]);
        $otp->request($data['reference'], $data['phone']);

        return response()->json(['message' => 'Si ces informations correspondent à un dossier, un code vient de vous être envoyé.'], 202);
    }

    /** Échange le code contre un jeton client. */
    public function token(Request $request, ClientOtp $otp): JsonResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:30'], 'phone' => ['required', 'string', 'max:25'], 'code' => ['required', 'digits:6'],
        ]);

        $ticket = $otp->verify($data['reference'], $data['phone'], $data['code'])
            ?? throw ValidationException::withMessages(['code' => 'Code incorrect ou expiré.']);

        return response()->json($this->access($ticket), 201);
    }

    /** @return array{id: string, client_token: string} */
    private function access(Ticket $ticket): array
    {
        return ['id' => $ticket->id, 'client_token' => ClientToken::issue($ticket)];
    }
}
