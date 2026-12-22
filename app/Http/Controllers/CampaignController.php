<?php

namespace App\Http\Controllers;

use App\Models\MarketingCampaign;
use App\Services\Broadcasts;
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

        return $this->ok('Campaign saved.');
    }

    /** Sends to every lead from a source (for example "meta-lead-ad"). Opted-out and contactless leads are skipped. */
    public function broadcast(Request $request, MarketingCampaign $campaign)
    {
        $this->must('marketing.send');
        $data = $request->validate([
            'source' => 'required_without:audience_id|nullable|string|max:40',
            'audience_id' => ['required_without:source', 'nullable', 'integer', new SchoolExists('audiences')],
            'body' => 'required|string|max:1000',
        ]);
        if (! empty($data['audience_id'])) {
            $audience = \App\Models\Audience::findOrFail($data['audience_id']);
            $res = Broadcasts::sendTo($campaign, \App\Services\Audiences::forBroadcast($audience), $data['body'], auth('web')->id());
        } else {
            $res = Broadcasts::send($campaign, $data['source'], $data['body'], auth('web')->id());
        }

        return $this->ok('Sent '.$res['sent'].', skipped '.$res['skipped_opt_out'].' opted out and '.$res['skipped_no_contact'].' without a contact.');
    }
}
