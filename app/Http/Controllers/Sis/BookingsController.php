<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Sis\BookableResource;
use App\Models\Sis\Booking;
use App\Models\Sis\Period;
use App\Models\Sis\Room;
use App\Services\Sis\Bookings;
use App\Services\Sis\SchoolCalendar;
use App\Services\Sis\CountryRules;
use App\Services\Sis\Sis;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** SIS > Bookings: a week view of rooms and equipment, with booking, cancelling and (setup) resource management. */
class BookingsController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_bookings.view');
        Sis::assertEnabled();

        $monday = Carbon::parse($request->query('week', Carbon::today()->toDateString()))->startOfWeek(Carbon::MONDAY);
        $working = CountryRules::workingDaysFor(Tenant::school());
        $days = collect(range(0, 6))->map(fn ($i) => $monday->copy()->addDays($i))
            ->filter(fn (Carbon $d) => in_array($d->dayOfWeekIso, $working, true))->values();

        $resources = BookableResource::with('campus:id,name')->orderBy('name')->get();
        $resource = $request->query('resource') ? $resources->firstWhere('id', (int) $request->query('resource')) : $resources->first();
        $user = auth('web')->user();

        $payload = [
            'week' => $monday->toDateString(),
            'prevWeek' => $monday->copy()->subWeek()->toDateString(),
            'nextWeek' => $monday->copy()->addWeek()->toDateString(),
            'days' => $days->map(fn (Carbon $d) => ['date' => $d->toDateString(), 'label' => $d->locale(app()->getLocale())->translatedFormat('D j M')])->values(),
            'resources' => $resources->map(fn (BookableResource $r) => $this->resourceRow($r))->values(),
            'resourceId' => $resource?->id,
            'grid' => $resource ? $days->mapWithKeys(fn (Carbon $d) => [$d->toDateString() => Bookings::day($resource, $d)])->all() : [],
            'periods' => $resource ? $this->periods($resource, $monday) : [],
            'campuses' => Campus::orderBy('name')->get(['id', 'name'])->values(),
            'rooms' => Room::orderBy('name')->get(['id', 'name', 'campus_id'])->values(),
            'can' => [
                'book' => (bool) $user?->can('sis_bookings.edit'),
                'manage' => (bool) $user?->can('sis_setup.edit'),
            ],
            'userId' => $user?->id,
        ];

        return Inertia::render('Sis/Bookings/Index', $payload);
    }

    public function store(Request $request)
    {
        $this->must('sis_bookings.edit');
        $data = $request->validate([
            'resource_id' => ['required', 'integer', Rule::exists('sis_bookable_resources', 'id')->where('school_id', Tenant::id())],
            'date' => ['required', 'date'],
            'period_id' => ['nullable', 'integer', Rule::exists('sis_periods', 'id')->where('school_id', Tenant::id())],
            'starts_at' => ['nullable', 'date_format:H:i'],
            'ends_at' => ['nullable', 'date_format:H:i'],
            'purpose' => ['nullable', 'string', 'max:120'],
        ]);
        $resource = BookableResource::findOrFail($data['resource_id']);
        Bookings::book($resource, auth('web')->user(), Carbon::parse($data['date']), $data, $data['purpose'] ?? '');

        return back()->with('success', __('sis_bookings.booked'));
    }

    public function destroy(Request $request)
    {
        $booking = Booking::findOrFail($request->route('booking'));
        $user = auth('web')->user();
        if ($booking->user_id !== $user?->id) {
            $this->must('sis_bookings.edit');
        }
        Bookings::cancel($booking, $user);

        return back()->with('success', __('sis_bookings.cancelled'));
    }

    public function storeResource(Request $request)
    {
        $this->must('sis_setup.edit');
        Bookings::saveResource($this->resourceData($request), null, auth('web')->user());

        return back()->with('success', __('sis_bookings.resource_saved'));
    }

    public function updateResource(Request $request)
    {
        $this->must('sis_setup.edit');
        Bookings::saveResource($this->resourceData($request), BookableResource::findOrFail($request->route('resource')), auth('web')->user());

        return back()->with('success', __('sis_bookings.resource_saved'));
    }

    private function resourceData(Request $request): array
    {
        $tenant = Tenant::id();

        return $request->validate([
            'campus_id' => ['required', 'integer', Rule::exists('campuses', 'id')->where('school_id', $tenant)],
            'room_id' => ['nullable', 'integer', Rule::exists('sis_rooms', 'id')->where('school_id', $tenant)],
            'name' => ['required', 'string', 'max:80'],
            'kind' => ['required', Rule::in(BookableResource::KINDS)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'is_active' => ['boolean'],
        ]);
    }

    /** Lesson periods of the campus's bell schedule on the week's first day, for booking on a period. */
    private function periods(BookableResource $resource, Carbon $day): array
    {
        $schedule = SchoolCalendar::scheduleFor($day, $resource->campus_id);

        return $schedule
            ? $schedule->periods()->where('is_break', false)->orderBy('sort')->get(['id', 'name'])->map(fn (Period $p) => ['id' => $p->id, 'label' => $p->name])->values()->all()
            : [];
    }

    private function resourceRow(BookableResource $r): array
    {
        return [
            'id' => $r->id, 'name' => $r->name, 'kind' => $r->kind, 'campus' => $r->campus?->name, 'campus_id' => $r->campus_id,
            'room_id' => $r->room_id, 'capacity' => $r->capacity, 'is_active' => (bool) $r->is_active,
        ];
    }
}
