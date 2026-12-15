<?php

namespace App\Domains\Projects\Http\Controllers;

use App\Domains\Projects\Application\TimeEntryService;
use App\Domains\Projects\Http\Requests\DeleteTimeEntriesRequest;
use App\Domains\Projects\Http\Requests\TimeEntriesRequest;
use App\Domains\Projects\Http\Resources\TimeEntryResource;
use App\Domains\Projects\Models\TimeEntry;
use App\Platform\Http\Controller;
use Illuminate\Http\Request;

/**
 * Endpoints for the time logged in the active company.
 */
class TimeEntriesController extends Controller
{
    private const DEFAULT_LIMIT = 10;

    public function __construct(
        private readonly TimeEntryService $timeEntries,
    ) {}

    /**
     * One page of entries, newest first, with the minutes the whole filtered
     * set adds up to (not just this page).
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', TimeEntry::class);

        $query = TimeEntry::query()
            ->whereCompany()
            ->with(['project', 'user', 'invoice'])
            ->applyFilters($request->all());

        $totals = (clone $query)->toBase()->reorder();
        $meta = [
            'total_minutes' => (int) (clone $totals)->sum('minutes'),
            'billable_minutes' => (int) (clone $totals)->where('billable', true)->sum('minutes'),
        ];

        $entries = $query
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->paginateData($request->input('limit', self::DEFAULT_LIMIT));

        return TimeEntryResource::collection($entries)->additional(['meta' => $meta]);
    }

    public function show(TimeEntry $timeEntry)
    {
        $this->authorize('view', $timeEntry);

        return new TimeEntryResource($timeEntry->load(['project', 'user', 'invoice']));
    }

    public function store(TimeEntriesRequest $request)
    {
        $this->authorize('create', TimeEntry::class);

        return new TimeEntryResource($this->timeEntries->create(
            $request->getTimeEntryPayload(),
            (int) $request->header('company'),
            (int) $request->user()->getAuthIdentifier(),
        ));
    }

    public function update(TimeEntriesRequest $request, TimeEntry $timeEntry)
    {
        $this->authorize('update', $timeEntry);

        return new TimeEntryResource($this->timeEntries->update($timeEntry, $request->getTimeEntryPayload()));
    }

    /**
     * Drop a batch of entries. Ids of another company are skipped quietly, and
     * a billed entry refuses the whole request.
     */
    public function delete(DeleteTimeEntriesRequest $request)
    {
        $this->authorize('delete multiple time entries');

        $own = TimeEntry::query()
            ->whereCompany()
            ->whereIn('id', $request->input('ids'))
            ->get();

        foreach ($own as $entry) {
            $this->authorize('delete', $entry);
        }

        foreach ($own as $entry) {
            $this->timeEntries->delete($entry);
        }

        return response()->json(['success' => true]);
    }
}
