<?php

namespace App\Http\Controllers;

use App\Jobs\SendCampaignBroadcast;
use App\Models\CampaignBroadcast;
use App\Models\MarketingCampaign;
use App\Services\Activities;
use App\Services\Broadcasts;
use App\Services\Messaging;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Rules\SchoolExists;

class CampaignController extends Controller
{
    public function index()
    {
        $this->must('marketing.view');

        return Inertia::render('Marketing/Index', [
            'campaigns' => MarketingCampaign::orderByDesc('id')->get()->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'channel' => $c->channel,
                'spend' => Money::format((int) $c->spend_minor, Tenant::school()->currency),
                'results' => Broadcasts::results($c),
            ]),
            'audiences' => \App\Models\Audience::orderBy('name')->get()->map(fn ($a) => [
                'id' => $a->id, 'name' => $a->name, 'filters' => $a->filters ?? [],
                'entity' => $a->entity ?? 'inquiries',
                'preview' => \App\Services\Audiences::preview($a->filters ?? [], $a->entity ?? 'inquiries'),
            ]),
            'canEdit' => (bool) auth('web')->user()?->can('marketing.edit'),
            'canSend' => (bool) auth('web')->user()?->can('marketing.send'),
            'broadcasts' => CampaignBroadcast::with('campaign')->latest('id')->limit(20)->get()->map(fn ($b) => [
                'id' => $b->id, 'campaign' => $b->campaign?->name, 'status' => $b->status,
                'sendAt' => $b->send_at?->copy()->setTimezone(Tenant::school()->timezone)->format('d M Y H:i'),
                'recipients' => $b->recipients, 'sent' => $b->sent, 'notSent' => $b->not_sent, 'alreadySent' => $b->already_sent,
                'skippedOptOut' => $b->skipped_opt_out, 'skippedNoContact' => $b->skipped_no_contact,
            ]),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('marketing.edit');
        $data = $request->validate([
            'name' => 'required|string|max:120', 'channel' => 'required|in:whatsapp,sms,email',
            'spend' => 'nullable|numeric|min:0|max:100000000',
        ]);
        MarketingCampaign::create([
            'name' => $data['name'], 'channel' => $data['channel'],
            'spend_minor' => Money::toMinor((string) ($data['spend'] ?? '0'), Tenant::school()->currency),
        ]);

        return $this->ok(__('ui.campaign.campaign_saved'));
    }

    /** Counts who would get the message. Sends nothing. */
    public function preview(Request $request, MarketingCampaign $campaign)
    {
        $this->must('marketing.send');
        $data = $this->broadcastData($request);

        return response()->json(Broadcasts::preview($campaign, $this->audienceQuery($data), $data['body']));
    }

    public function test(Request $request, MarketingCampaign $campaign)
    {
        $this->must('marketing.send');
        $data = $request->validate(['to' => 'required|string|max:120', 'body' => 'required|string|max:1000']);
        $message = Messaging::send($campaign->channel, null, $data['to'], __('messaging.broadcast.test_prefix').' '.$campaign->name,
            str_replace('{parent}', (string) auth()->user()->name, $data['body']), null, auth()->id(), purpose: Messaging::TRANSACTIONAL);

        return match ($message?->status) {
            'Not configured' => back()->with('error', __('messaging.flash.not_configured')),
            'Failed' => back()->with('error', __('messaging.flash.failed')),
            default => $this->ok(__('messaging.flash.test_sent')),
        };
    }

    /** Queues the broadcast now, or schedules it. The time is read in the school's time zone. */
    public function broadcast(Request $request, MarketingCampaign $campaign)
    {
        $this->must('marketing.send');
        $data = $this->broadcastData($request) + ['send_at' => null];
        $data['send_at'] = $request->validate(['send_at' => 'nullable|date'])['send_at'] ?? null;
        $this->audienceQuery($data);

        $at = $data['send_at'] ? Carbon::parse($data['send_at'], Tenant::school()->timezone)->utc() : now();
        $broadcast = CampaignBroadcast::create([
            'marketing_campaign_id' => $campaign->id, 'audience_id' => $data['audience_id'] ?? null,
            'source' => empty($data['audience_id']) ? $data['source'] : null, 'body' => $data['body'],
            'status' => 'scheduled', 'send_at' => $at, 'created_by' => auth()->id(),
        ]);
        Activities::log($campaign, 'system', 'Broadcast #'.$broadcast->id.' created for '.$at->toDateTimeString().' UTC', auth()->id());

        if ($at->lte(now())) {
            SendCampaignBroadcast::dispatch(Tenant::id(), $broadcast->id);

            return $this->ok(__('messaging.flash.broadcast_queued'));
        }

        return $this->ok(__('messaging.flash.broadcast_scheduled'));
    }

    public function cancel(CampaignBroadcast $broadcast)
    {
        $this->must('marketing.send');
        abort_unless($broadcast->status === 'scheduled', 422);
        $broadcast->update(['status' => 'cancelled', 'cancelled_by' => auth()->id(), 'cancelled_at' => now()]);
        Activities::log($broadcast->campaign, 'system', 'Broadcast #'.$broadcast->id.' cancelled', auth()->id());

        return $this->ok(__('messaging.flash.broadcast_cancelled'));
    }

    private function broadcastData(Request $request): array
    {
        return $request->validate([
            'source' => 'required_without:audience_id|nullable|string|max:40',
            'audience_id' => ['required_without:source', 'nullable', 'integer', new SchoolExists('audiences')],
            'body' => 'required|string|max:1000',
        ]);
    }

    /** 422 when there is nothing to target, including another school's audience. */
    private function audienceQuery(array $data): Builder
    {
        $query = Broadcasts::queryFor((int) ($data['audience_id'] ?? 0) ?: null, $data['source'] ?? null);
        abort_unless($query, 422);

        return $query;
    }
}
