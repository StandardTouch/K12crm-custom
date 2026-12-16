<?php

namespace App\Services\AiSales;

use App\Models\Inquiry;
use App\Models\Tag;
use App\Models\TagSuggestion;
use Illuminate\Support\Facades\DB;

class Tags
{
    public const STARTERS = [
        ['name' => 'Hot lead', 'colour' => '#E0287D', 'is_factual' => false],
        ['name' => 'Fee concern', 'colour' => '#FDB913', 'is_factual' => false],
        ['name' => 'Sibling', 'colour' => '#5BC5E8', 'is_factual' => true],
        ['name' => 'Needs transport', 'colour' => '#8E3A9D', 'is_factual' => true],
        ['name' => 'Tour booked', 'colour' => '#2E9E6B', 'is_factual' => true],
    ];

    public static function seedStarters(): void
    {
        foreach (self::STARTERS as $t) {
            Tag::firstOrCreate(['name' => $t['name']], $t);
        }
    }

    public static function apply(Inquiry $lead, Tag $tag, string $source = 'staff', ?int $userId = null): void
    {
        DB::table('taggables')->updateOrInsert(
            ['tag_id' => $tag->id, 'taggable_type' => $lead->getMorphClass(), 'taggable_id' => $lead->id],
            ['school_id' => $lead->school_id, 'source' => $source, 'applied_by' => $userId, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    public static function remove(Inquiry $lead, Tag $tag): void
    {
        DB::table('taggables')->where(['tag_id' => $tag->id, 'taggable_type' => $lead->getMorphClass(), 'taggable_id' => $lead->id])->delete();
    }

    /** Tag names per lead id, for the board and list. Two queries however many leads there are. */
    public static function forLeads(array $ids): array
    {
        $rows = DB::table('taggables')->join('tags', 'tags.id', '=', 'taggables.tag_id')
            ->where('taggable_type', (new Inquiry)->getMorphClass())->whereIn('taggable_id', $ids)
            ->get(['taggable_id', 'tags.id', 'tags.name', 'tags.colour']);
        $out = [];
        foreach ($rows as $r) {
            $out[$r->taggable_id][] = ['id' => $r->id, 'name' => $r->name, 'colour' => $r->colour];
        }

        return $out;
    }

    /**
     * Rule-based suggestions from what the lead has said. AI may propose; only staff approval applies a tag,
     * unless the tag is marked "AI can apply" and is not factual-sensitive.
     */
    public static function suggest(Inquiry $lead): int
    {
        $text = mb_strtolower(($lead->message ?? '').' '.$lead->activities()->take(10)->get()->pluck('body')->implode(' '));
        $rules = ['Fee concern' => ['fee', 'expensive', 'cost', 'discount', 'رسوم'], 'Sibling' => ['sibling', 'brother', 'sister', 'أخ'], 'Needs transport' => ['bus', 'transport', 'حافلة']];
        $n = 0;
        foreach ($rules as $name => $words) {
            $hit = collect($words)->first(fn ($w) => str_contains($text, $w));
            $tag = Tag::where('name', $name)->first();
            if (!$hit || !$tag) {
                continue;
            }
            $has = DB::table('taggables')->where(['tag_id' => $tag->id, 'taggable_id' => $lead->id, 'taggable_type' => $lead->getMorphClass()])->exists();
            $pending = TagSuggestion::where(['tag_id' => $tag->id, 'inquiry_id' => $lead->id])->where('status', 'pending')->exists();
            if ($has || $pending) {
                continue;
            }
            TagSuggestion::create(['tag_id' => $tag->id, 'inquiry_id' => $lead->id, 'reason' => "Mentions \"{$hit}\"", 'evidence' => ['keyword' => $hit]]);
            $n++;
        }

        return $n;
    }

    public static function decide(TagSuggestion $s, bool $approve, int $userId): void
    {
        $s->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $userId]);
        if ($approve) {
            self::apply(Inquiry::findOrFail($s->inquiry_id), $s->tag, 'ai_approved', $userId);
        }
    }
}
