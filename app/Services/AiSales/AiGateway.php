<?php

namespace App\Services\AiSales;

use App\Models\AiAction;
use App\Models\HermesProfile;
use App\Models\Inquiry;
use App\Services\Ai;
use App\Support\Tenant;

/**
 * The only door to a model for the sales features. It checks the master switch and the feature switch, picks the
 * engine, and writes the action history (mode, purpose, lead, what was sent, outcome). The CRM, not the model,
 * validates and sends; the model only proposes.
 */
class AiGateway
{
    public const POLICY_VERSION = 1;

    public static function engine(): Engine
    {
        $profile = HermesProfile::where('status', 'Ready')->first();
        if ($profile) {
            return new HermesEngine($profile);
        }

        return Ai::usingLlm() ? new DirectEngine : new NullEngine;
    }

    /**
     * @param  string  $mode  coach|assistant|autopilot
     * @param  string  $feature  one of Ai::FEATURES
     * @param  callable|string  $fallback  canned or rule-based text used when the model is off or fails
     * @return array{text:string, mode:string, action:?AiAction}
     */
    public static function run(string $mode, string $feature, ?Inquiry $lead, string $system, string $extra, callable|string $fallback, int $maxTokens = 400): array
    {
        $fallbackText = fn () => is_callable($fallback) ? $fallback() : $fallback;

        if (!Ai::feature($feature)) {
            return ['text' => $fallbackText(), 'mode' => 'off', 'action' => null];
        }

        $ctx = $lead ? LeadContext::build($lead) : ['text' => '', 'fields' => []];
        $engine = self::engine();
        $text = $engine->name() === 'null' ? null : $engine->complete($system, trim($ctx['text']."\n\n".$extra), $maxTokens);

        $action = AiAction::create([
            'inquiry_id' => $lead?->id,
            'mode' => $mode,
            'purpose' => $feature,
            'engine' => $engine->name(),
            'provider' => $engine->name() === 'direct' ? Ai::aiSettings()['provider'] : $engine->name(),
            'model' => Ai::aiSettings()['model'],
            'cost' => $text === null ? null : Ai::lastCost(),
            'fields_sent' => $text === null ? [] : $ctx['fields'],
            'output' => $text ?? $fallbackText(),
            'status' => $text === null ? 'failed' : 'draft',
            'stop_reason' => $text === null ? (Ai::spendCapReached() ? 'monthly spend cap reached, rules used' : 'no model answer, rules used') : null,
            'policy_version' => self::POLICY_VERSION,
            'user_id' => auth('web')->id(),
        ]);

        return ['text' => $text ?? $fallbackText(), 'mode' => $text === null ? 'rules' : 'llm', 'action' => $action];
    }
}
