<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\InterpretSupplyReportRequest;
use App\Support\GeminiSupplyInterpreter;
use App\Support\GeminiUnavailableException;
use Illuminate\Http\JsonResponse;

/**
 * Suggests an area and status from free text. Nothing is saved here: the user confirms or
 * corrects the suggestion and submits it through the normal supply report endpoint.
 */
class SupplyReportInterpretationController extends Controller
{
    public function store(InterpretSupplyReportRequest $request, GeminiSupplyInterpreter $interpreter): JsonResponse
    {
        try {
            $suggestion = $interpreter->interpret(trim($request->string('text')->toString()));
        } catch (GeminiUnavailableException $exception) {
            return response()->json([
                'message' => 'Could not read your message right now. Please use the buttons for your area.',
                'reason' => $exception->reason,
            ], 503);
        }

        $missing = array_keys(array_filter($suggestion, fn (mixed $value): bool => $value === null));

        return response()->json([
            'data' => [
                ...$suggestion,
                'missing' => $missing,
            ],
        ]);
    }
}
