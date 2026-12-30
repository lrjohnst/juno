<?php

namespace App\Http\Controllers\Agent;

use App\Enums\DispatchEventLabel;
use App\Http\Controllers\Controller;
use App\Models\Dispatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Een Claude Code-opdracht aanvragen. De handler start niets: de dispatch krijgt het event Requested en de
 * kernel voert hem uit na de huidige opdracht van de tick (GET /ticks/{tick}/dispatches/requested). Het
 * antwoord leest de agent bij zijn volgende tick via GET /agent/dispatches.
 */
class DispatchRequestController extends Controller
{
    use CurrentAgent;

    /**
     * {prompt, chat?}. chat: 'current' (standaard: de chat van de agent), 'new' of de session_id van een
     * eigen chat (zie GET /agent/chats). Hoogstens juno.agent_dispatch_requests_per_tick aanvragen per tick.
     */
    public function store(Request $request): JsonResponse
    {
        [$tick, $agent] = $this->currentAgent();
        $data = $request->validate([
            // De kernel geeft de prompt als argument door (limiet 128 KB per argument, tot 4 bytes per teken).
            'prompt' => ['required', 'string', 'max:30000'],
            'chat' => ['nullable', 'string'],
        ]);
        $chat = $data['chat'] ?? 'current';

        if (! in_array($chat, ['current', 'new'], true) && (! Str::isUuid($chat) || ! $agent->hasChat($chat))) {
            return response()->json(['message' => "chat moet 'current', 'new' of de session_id van een eigen chat zijn."], 422);
        }

        $limit = (int) config('juno.agent_dispatch_requests_per_tick');
        $requested = $agent->dispatches()->where('tick_id', $tick->id)
            ->whereHas('events', fn ($e) => $e->where('label', DispatchEventLabel::Requested))->count();

        if ($requested >= $limit) {
            return response()->json(['message' => "Hoogstens {$limit} aanvragen per tick."], 409);
        }

        $sessionId = match ($chat) {
            'new' => null,
            'current' => $agent->getSessionId(),
            default => $chat,
        };

        $dispatch = DB::transaction(function () use ($tick, $agent, $data, $sessionId) {
            $dispatch = $tick->dispatches()->create([
                'agent_id' => $agent->id,
                'prompt' => $data['prompt'],
                'permission_mode' => Dispatch::PERMISSION_MODES[0],
                'resume_session_id' => $sessionId,
            ]);
            $dispatch->setStatus(['label' => DispatchEventLabel::Requested, 'description' => "Aangevraagd door {$agent->name}."]);

            return $dispatch;
        });

        return response()->json([
            'id' => $dispatch->id,
            'status' => DispatchEventLabel::Requested,
            'chat' => $sessionId,
            'message' => 'De kernel voert deze opdracht uit na je huidige opdracht. Lees het antwoord bij je volgende tick via GET /agent/dispatches.',
        ], 201);
    }
}
