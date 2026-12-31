<?php

use BrunosCode\TranslationHandler\Facades\TranslationHandler;
use BrunosCode\TranslationHandler\Mcp\Tools\DiffTranslationsTool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Laravel\Mcp\Request;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->root = storage_path('diff-'.uniqid());
    $this->from = $this->root.'/before';
    $this->to = $this->root.'/after';
    File::ensureDirectoryExists($this->from);
    File::ensureDirectoryExists($this->to);
    $this->source = $this->from.'/test-translations.csv';
    $this->destination = $this->to.'/test-translations.csv';
    File::put($this->source, "key;en;it\ntest1.a.title;Hi;Ciao\ntest1.old;Old;Prima\ntest2.same;Yes;Si\n");
    File::put($this->destination, "key;en;it\ntest1.a.title;\"Hi;\nthere\";Ciao\ntest1.new;New;Dopo\ntest2.same;Yes;Si\n");
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('compares two paths with a quoted multiline value and writes neither source', function () {
    $before = [File::get($this->source), File::get($this->destination)];
    $options = TranslationHandler::getOptions();
    $status = Artisan::call('translation-handler:diff', [
        'from' => 'csv_file',
        'to' => 'csv_file',
        '--from-path' => $this->from,
        '--to-path' => $this->to,
        '--locales' => ['en'],
        '--file-names' => ['test1'],
        '--json' => true,
    ]);

    expect($status)->toBe(1)
        ->and(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR))->toBe([
            ['status' => 'changed', 'key' => 'test1.a.title', 'locale' => 'en', 'from' => 'Hi', 'to' => "Hi;\nthere"],
            ['status' => 'added', 'key' => 'test1.new', 'locale' => 'en', 'from' => null, 'to' => 'New'],
            ['status' => 'removed', 'key' => 'test1.old', 'locale' => 'en', 'from' => 'Old', 'to' => null],
        ])
        ->and(TranslationHandler::getOptions())->toBe($options)
        ->and($options->locales)->toBe(['en', 'it'])
        ->and([File::get($this->source), File::get($this->destination)])->toBe($before);
});

it('limits the table to requested statuses and ignores unchanged entries', function () {
    $this->artisan('translation-handler:diff', [
        'from' => 'csv_file', 'to' => 'csv_file',
        '--from-path' => $this->from, '--to-path' => $this->to,
        '--only' => 'added,removed', '--locales' => ['it'],
    ])->expectsTable(['Status', 'Key', 'Locale', 'From', 'To'], [
        ['added', 'test1.new', 'it', null, 'Dopo'],
        ['removed', 'test1.old', 'it', 'Prima', null],
    ])->assertExitCode(1);
});

it('distinguishes a missing translation from a present null or empty value', function () {
    foreach ([$this->from, $this->to] as $path) {
        File::ensureDirectoryExists($path.'/en');
    }
    File::put($this->from.'/en/test1.php', '<?php return ["a" => ["title" => null], "b" => null];');
    File::put($this->to.'/en/test1.php', '<?php return ["a" => ["title" => ""], "c" => null];');
    $rows = TranslationHandler::diff('php_file', 'php_file', $this->from, $this->to, ['en']);

    expect(array_column($rows, 'status'))->toBe(['changed', 'removed', 'added'])
        ->and(array_column($rows, 'key'))->toBe(['test1.a.title', 'test1.b', 'test1.c']);
});

it('reports equality across CSV and the database', function () {
    $this->prepareCsvTranslations();
    $this->prepareDbTranslations();
    try {
        $this->artisan('translation-handler:diff csv_file db --json')
            ->expectsOutput('[]')->assertSuccessful();
    } finally {
        $this->cleanCsvTranslations();
    }
});

it('rejects an unknown status instead of reporting equality', function () {
    $this->artisan('translation-handler:diff csv_file db --only=typo')->assertExitCode(2);
});

it('exposes the same differences through the tool without changing the configured scope', function () {
    $this->preparePhpTranslations();
    $this->prepareCsvTranslations();
    try {
        $tool = new DiffTranslationsTool;
        $request = new Request([
            'from' => 'php_file', 'to' => 'csv_file',
            'locales' => ['en'], 'fileNames' => ['test1'], 'only' => ['removed'],
        ]);
        $response = $tool->handle($request);
        expect($response->isError())->toBeFalse()
            ->and(json_decode((string) $response->content(), true, flags: JSON_THROW_ON_ERROR))
            ->toBe(TranslationHandler::diff('php_file', 'csv_file', locales: ['en'], fileNames: ['test1'], only: ['removed']))
            ->and($tool->handle(new Request(['from' => 'bad', 'to' => 'db']))->isError())->toBeTrue()
            ->and($tool->handle(new Request(['from' => 'php_file', 'to' => 'db', 'fileNames' => ['unknown']]))->isError())->toBeTrue();
    } finally {
        $this->cleanPhpTranslations();
        $this->cleanCsvTranslations();
    }
});
