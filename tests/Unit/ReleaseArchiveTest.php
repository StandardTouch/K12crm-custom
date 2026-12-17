<?php

use App\Support\ReleaseArchive;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/release-test-'.uniqid();
    mkdir($this->dir, 0755, true);
});

afterEach(function () {
    exec('rm -rf '.escapeshellarg($this->dir));
});

function makeZip(string $path, array $files): void
{
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $contents) {
        $zip->addFromString($name, $contents);
    }
    $zip->close();
}

it('writes release files and skips protected server paths', function () {
    $zip = $this->dir.'/release.zip';
    makeZip($zip, [
        'app/Foo.php' => '<?php',
        '.env' => 'SECRET=bad',
        'storage/logs/a.log' => 'log',
        'public/uploads/logos/school.png' => 'png',
        'public/build/manifest.json' => '{}',
    ]);

    $written = ReleaseArchive::extract($zip, $this->dir.'/app');

    expect($written)->toBe(2)
        ->and(file_exists($this->dir.'/app/app/Foo.php'))->toBeTrue()
        ->and(file_exists($this->dir.'/app/public/build/manifest.json'))->toBeTrue()
        ->and(file_exists($this->dir.'/app/.env'))->toBeFalse()
        ->and(file_exists($this->dir.'/app/storage/logs/a.log'))->toBeFalse()
        ->and(file_exists($this->dir.'/app/public/uploads/logos/school.png'))->toBeFalse();
});

it('refuses an archive with a path that leaves the app folder, and writes nothing', function () {
    $zip = $this->dir.'/release.zip';
    makeZip($zip, [
        'app/Good.php' => '<?php',
        '../evil.php' => '<?php evil',
    ]);

    expect(fn () => ReleaseArchive::extract($zip, $this->dir.'/app'))
        ->toThrow(RuntimeException::class, 'unsafe path');
    expect(file_exists($this->dir.'/app/app/Good.php'))->toBeFalse();
    expect(file_exists($this->dir.'/evil.php'))->toBeFalse();
});
