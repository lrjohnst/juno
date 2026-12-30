<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Dispatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * De eigen opdrachten en antwoorden van de agent van de tick die loopt (dispatches.agent_id), alleen lezen.
 * Niet die van collega's: de chat van een agent is van hem. De session_id is het gesprek dat voortgezet kan worden.
 */
class DispatchController extends Controller
{
    use CurrentAgent;

    /**
     * Standaard de laatste juno.agent_dispatch_limit opdrachten, nieuwste eerst. ?limit= (hoogstens 50);
     * ?before=<id> geeft de opdrachten daarvoor, om verder terug te lezen.
     */
    public function index(Request $request): JsonResponse
    {
        [, $agent] = $this->currentAgent();
        $data = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            'before' => ['nullable', 'integer', 'min:1'],
        ]);
        $limit = $data['limit'] ?? (int) config('juno.agent_dispatch_limit');

        $dispatches = Dispatch::where('agent_id', $agent->id)
            ->when($data['before'] ?? null, fn ($q, $before) => $q->where('id', '<', $before))
            ->with(['latestEvent', 'result'])
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return response()->json([
            'dispatches' => $dispatches->map(fn (Dispatch $dispatch) => [
                'id' => $dispatch->id,
                'tick_id' => $dispatch->tick_id,
                'status' => $dispatch->latestEvent?->label,
                'prompt' => $dispatch->prompt,
                'session_id' => $dispatch->result?->session_id,
                'output' => $dispatch->result?->output,
                'duration_ms' => $dispatch->result?->duration_ms,
                'created_at' => $dispatch->created_at,
            ]),
        ]);
    }
}
