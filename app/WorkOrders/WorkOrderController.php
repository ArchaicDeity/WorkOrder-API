<?php

namespace App\WorkOrders;

use App\Http\ApiInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkOrderController
{
    private const VERSION = ['required', 'integer', 'min:1'];

    public function __construct(private readonly Workflow $workflow) {}

    public function show(Request $request, int $order): JsonResponse
    {
        return response()->json(['data' => WorkOrder::query()->visibleTo($request->user())->findOrFail($order)]);
    }

    public function store(Request $request): JsonResponse
    {
        $values = ApiInput::body($request, [
            'customer_id' => ['required', 'integer', 'min:1', 'exists:customers,id'],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ]);

        return response()->json(['data' => $this->workflow->create($values)], 201);
    }

    public function update(Request $request, int $order): JsonResponse
    {
        $values = ApiInput::body($request, [
            'version' => self::VERSION,
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ]);
        $version = (int) $values['version'];
        unset($values['version']);
        abort_if($values === [], 422, 'Supply at least one field to update.');

        return response()->json(['data' => $this->workflow->edit($request->user(), $order, $version, $values)]);
    }
}
