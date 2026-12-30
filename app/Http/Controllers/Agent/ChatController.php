<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\DispatchResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * De eigen chats van de agent van de tick die loopt, alleen lezen. Een chat is geen eigen record: het is
 * een session_id, en hij is van de agent van wie de dispatches die session_id dragen (dispatches.agent_id).
 * Een nieuwe chat begint na een SessionReset of bij de eerste dispatch.
 */
class ChatController extends Controller
{
    use CurrentAgent;

    /**
     * De chats met een geslaagde dispatch, laatst gebruikte eerst. ?limit= (standaard
     * juno.agent_dispatch_limit, hoogstens 50). 'current' is de chat die de volgende dispatch voortzet.
     */
    public function index(Request $request): JsonResponse
    {
        [, $agent] = $this->currentAgent();
        $data = $request->validate(['limit' => ['nullable', 'integer', 'min:1', 'max:50']]);

        $current = $agent->getSessionId();

        $chats = DispatchResult::query()
            ->join('dispatches', 'dispatches.id', '=', 'dispatch_results.dispatch_id')
            ->where('dispatches.agent_id', $agent->id)
            ->whereNotNull('dispatch_results.session_id')
            ->groupBy('dispatch_results.session_id')
            ->selectRaw('dispatch_results.session_id as session_id, count(*) as dispatches, min(dispatches.tick_id) as first_tick_id, max(dispatches.tick_id) as last_tick_id, max(dispatches.id) as last_dispatch_id, max(dispatch_results.created_at) as last_used_at')
            ->orderByDesc('last_dispatch_id')
            ->limit($data['limit'] ?? (int) config('juno.agent_dispatch_limit'))
            ->get();

        return response()->json([
            'chats' => $chats->map(fn ($chat) => [
                'session_id' => $chat->session_id,
                'current' => $chat->session_id === $current,
                'dispatches' => (int) $chat->dispatches,
                'first_tick_id' => (int) $chat->first_tick_id,
                'last_tick_id' => (int) $chat->last_tick_id,
                'last_dispatch_id' => (int) $chat->last_dispatch_id,
                'last_used_at' => $chat->last_used_at,
            ]),
        ]);
    }
}
