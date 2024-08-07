<?php

namespace App\WorkOrders;

use App\Http\ApiInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class WorkOrderController
{
    private const VERSION = ['required', 'integer', 'min:1'];

    public function __construct(private readonly Workflow $workflow) {}

    public function index(Request $request): JsonResponse
    {
        $filters = ApiInput::query($request, [
            'status' => ['sometimes', Rule::enum(Status::class)],
            'customer_id' => ['sometimes', 'integer', 'min:1'],
            'technician_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = WorkOrder::query()->visibleTo($request->user());
        foreach (['status', 'customer_id', 'technician_id'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        return response()->json($query->orderByDesc('id')->paginate($filters['per_page'] ?? 25)->appends($filters));
    }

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

    public function assign(Request $request, int $order): JsonResponse
    {
        $values = ApiInput::body($request, [
            'version' => self::VERSION,
            'technician_id' => ['present', 'nullable', 'integer', 'min:1', 'exists:technicians,id'],
        ]);
        $assignee = $values['technician_id'];

        return response()->json(['data' => $this->workflow->assign(
            $request->user(), $order, (int) $values['version'], $assignee === null ? null : (int) $assignee,
        )]);
    }

    public function transition(Request $request, int $order): JsonResponse
    {
        $values = ApiInput::body($request, [
            'version' => self::VERSION,
            'status' => ['required', Rule::in(['in_progress', 'resolved', 'cancelled'])],
        ]);

        return response()->json(['data' => $this->workflow->transition(
            $request->user(), $order, (int) $values['version'], Status::from($values['status']),
        )]);
    }
}
