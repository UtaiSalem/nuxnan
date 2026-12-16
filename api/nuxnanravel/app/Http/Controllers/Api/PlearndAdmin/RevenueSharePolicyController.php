<?php

namespace App\Http\Controllers\Api\PlearndAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RevenueSharePolicy\StoreRevenueSharePolicyRequest;
use App\Http\Requests\RevenueSharePolicy\UpdateRevenueSharePolicyRequest;
use App\Http\Resources\RevenueSharePolicy\RevenueSharePolicyResource;
use App\Models\CampaignDeliveryEvent;
use App\Models\RevenueSharePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RevenueSharePolicyController extends Controller
{
    public function index(Request $r)
    {
        $q = RevenueSharePolicy::with('creator')->latest();
        if ($r->filled('scope_type')) {
            $q->where('scope_type', $r->scope_type);
        } if ($r->filled('scope_id')) {
            $q->where('scope_id', $r->scope_id);
        } if ($r->boolean('active_only')) {
            $q->active();
        } if ($r->filled('search')) {
            $q->where('notes', 'like', '%'.$r->search.'%');
        }

        return RevenueSharePolicyResource::collection($q->paginate($r->integer('per_page', 15)));
    }

    public function store(StoreRevenueSharePolicyRequest $r)
    {
        return DB::transaction(function () use ($r) {
            $data = $r->validated();
            $version = $this->nextVersion($data['scope_type'], $data['scope_id'] ?? null);

            return new RevenueSharePolicyResource(RevenueSharePolicy::create($data + ['created_by' => auth()->id(), 'version' => $version]));
        }, 5);
    }

    public function update(RevenueSharePolicy $policy, UpdateRevenueSharePolicyRequest $r)
    {
        return DB::transaction(function () use ($policy, $r) {
            $data = $r->validated();
            $version = $this->nextVersion($data['scope_type'], $data['scope_id'] ?? null);
            $policy->update($data + ['version' => $version]);

            return new RevenueSharePolicyResource($policy->fresh('creator'));
        }, 5);
    }

    private function nextVersion(string $scopeType, ?int $scopeId): int
    {
        $policies = RevenueSharePolicy::query()
            ->where('scope_type', $scopeType)
            ->when($scopeId === null, fn ($q) => $q->whereNull('scope_id'), fn ($q) => $q->where('scope_id', $scopeId))
            ->lockForUpdate()
            ->get(['version']);

        return (int) $policies->max('version') + 1;
    }

    public function usage(RevenueSharePolicy $policy)
    {
        $count = CampaignDeliveryEvent::where('metadata', 'like', '%"policy_id":'.$policy->id.'%')->count();

        return response()->json(['policy_id' => $policy->id, 'usage_count' => $count]);
    }
}
