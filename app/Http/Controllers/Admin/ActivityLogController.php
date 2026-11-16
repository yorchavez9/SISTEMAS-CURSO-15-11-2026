<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Company\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

class ActivityLogController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function index(Request $request): Response
    {
        $companyId = $this->context->companyOrFail()->id;
        $query = ListQuery::from($request, ['created_at'], 'created_at', 'desc', ['log']);

        $activities = Activity::query()
            ->where('company_id', $companyId)
            ->with('causer')
            ->when($query->filters['log'] ?? null, fn (Builder $q, string $log) => $q->where('log_name', $log))
            ->when($query->search, fn (Builder $q) => $q->where('description', 'like', $query->likePattern()))
            ->orderBy('created_at', $query->direction)
            ->orderBy('id', $query->direction)
            ->paginate($query->perPage)
            ->withQueryString()
            ->through(fn (Activity $activity) => [
                'id' => $activity->id,
                'log' => $activity->log_name,
                'event' => $activity->event,
                'description' => $activity->description,
                'causer' => $activity->causer instanceof User ? $activity->causer->name : null,
                'subject_type' => $activity->subject_type !== null ? class_basename($activity->subject_type) : null,
                'properties' => $activity->properties?->toArray() ?? [],
                'created_at' => $activity->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/activity/index', [
            'activities' => $activities,
            'query' => $query->toArray(),
            'logs' => Activity::query()
                ->where('company_id', $companyId)
                ->distinct()
                ->orderBy('log_name')
                ->pluck('log_name')
                ->filter()
                ->values(),
        ]);
    }
}
