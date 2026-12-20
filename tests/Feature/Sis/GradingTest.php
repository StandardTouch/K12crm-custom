<?php

use App\Models\School;
use App\Models\Sis\GradingScheme;
use App\Services\Sis\Grading;
use Illuminate\Validation\ValidationException;

/** A school with SIS on or off. */
function grSchool(string $slug, bool $on = true): School
{
    $school = makeSchool($slug);
    $school->forceFill(['sis_enabled' => $on, 'sis_enabled_at' => $on ? now() : null])->save();

    return $school->fresh();
}

it('finds the band for a percentage and rounds before it looks', function () {
    $school = grSchool('gr-bands');

    inSchool($school, function () {
        $letter = Grading::createFromPreset('us_letter');

        expect(Grading::band($letter, 89.5)['label'])->toBe('A')
            ->and(Grading::band($letter, 89.4)['label'])->toBe('B')
            ->and(Grading::band($letter, 60)['label'])->toBe('D')
            ->and(Grading::band($letter, 0)['label'])->toBe('F')
            ->and(Grading::band($letter, 100)['points'])->toEqual(4.0);

        $gcse = Grading::createFromPreset('uk_gcse');
        expect(Grading::band($gcse, 45)['label'])->toBe('4')
            ->and(Grading::band($gcse, 45)['label_ar'])->toBe('4');

        $halfDown = new GradingScheme(['rounding_decimals' => 0, 'rounding_mode' => 'half_down']);
        expect(Grading::round($halfDown, 89.5))->toBe(89.0)
            ->and(Grading::round(new GradingScheme(['rounding_decimals' => 1, 'rounding_mode' => 'half_up']), 89.46))->toBe(89.5);
    });
});

it('gives the most specific scheme: campus over school-wide, curriculum next, year last', function () {
    $school = grSchool('gr-scope');

    inSchool($school, function () use ($school) {
        $campus = \App\Models\Campus::first()->id;
        $wide = Grading::createFromPreset('percentage');
        $atCampus = Grading::createFromPreset('us_letter', ['campus_id' => $campus]);

        expect(Grading::schemeFor(null, null, null)->id)->toBe($wide->id)
            ->and(Grading::schemeFor($campus, null, null)->id)->toBe($atCampus->id)
            ->and(Grading::schemeFor(null, null, null)->id)->not->toBe($atCampus->id);
    });
});

it('saves in place when a scheme is not in use, and makes version 2 when it is locked', function () {
    $school = grSchool('gr-version');

    inSchool($school, function () {
        $scheme = Grading::createFromPreset('percentage');
        $bands = [['min' => 0, 'max' => 100, 'label' => 'Pass', 'label_ar' => null, 'points' => null]];

        $same = Grading::save($scheme, ['bands' => $bands]);
        expect($same->id)->toBe($scheme->id)->and($same->version)->toBe(1)->and($same->bands)->toHaveCount(1);

        $scheme->forceFill(['locked_at' => now()])->save();
        $next = Grading::save($scheme->fresh(), ['bands' => $bands, 'name' => 'Percentage v2']);

        $old = GradingScheme::find($scheme->id);
        expect($next->id)->not->toBe($scheme->id)
            ->and($next->version)->toBe(2)
            ->and($next->parent_id)->toBe($scheme->id)
            ->and($next->name)->toBe('Percentage v2')
            ->and($next->is_active)->toBeTrue()
            ->and($old->is_active)->toBeFalse()
            ->and($old->name)->toBe('Percentage')
            ->and($old->bands)->toHaveCount(1);
    });
});

it('rejects bands that start at the same value or have a max below the min', function () {
    $school = grSchool('gr-reject');

    inSchool($school, function () {
        $scheme = Grading::createFromPreset('percentage');
        expect(fn () => Grading::save($scheme, ['bands' => [
            ['min' => 50, 'max' => 60, 'label' => 'A'], ['min' => 50, 'max' => 70, 'label' => 'B'],
        ]]))->toThrow(ValidationException::class)
            ->and(fn () => Grading::save($scheme, ['bands' => [['min' => 60, 'max' => 50, 'label' => 'A']]]))->toThrow(ValidationException::class);
    });
});

it('serves the grading pages to a registrar, refuses a teacher, and returns 404 with SIS off', function () {
    $on = grSchool('gr-pages');
    $off = grSchool('gr-off', false);
    $registrar = staffIn($on, 'Registrar');
    $teacher = staffIn($on, 'Teacher');

    $scheme = inSchool($on, fn () => Grading::createFromPreset('early_years'));

    $this->actingAs($registrar)->withSession(['school_id' => $on->id])->get('/sis/setup/grading')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Sis/Setup/Grading', false)->has('schemes', 1));
    $this->actingAs($registrar)->withSession(['school_id' => $on->id])->get('/sis/setup/grading/'.$scheme->id.'/edit')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Sis/Setup/GradingEdit', false)->where('scheme.name', 'Early years rubric'));

    $this->actingAs($registrar)->withSession(['school_id' => $on->id])
        ->getJson('/sis/setup/grading/'.$scheme->id.'/band?percent=85')
        ->assertOk()->assertJsonPath('band.label', 'Exceeding');

    $this->actingAs($registrar)->withSession(['school_id' => $on->id])
        ->post('/sis/setup/grading', ['preset' => 'ib'])->assertRedirect();
    expect(inSchool($on, fn () => GradingScheme::count()))->toBe(2);

    $this->actingAs($teacher)->withSession(['school_id' => $on->id])->get('/sis/setup/grading')->assertForbidden();
    $this->actingAs(staffIn($off, 'Registrar'))->withSession(['school_id' => $off->id])->get('/sis/setup/grading')->assertNotFound();
});
