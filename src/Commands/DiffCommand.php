<?php

namespace BrunosCode\TranslationHandler\Commands;

use BrunosCode\TranslationHandler\Facades\TranslationHandler;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

class DiffCommand extends Command
{
    public $signature = 'translation-handler:diff
                            {from} {to}
                            {--from-path=} {--to-path=}
                            {--locales=*} {--file-names=*}
                            {--only= : Comma-separated list of added, changed, removed}
                            {--json : Print the differences as JSON}';

    public $description = 'Compare translations by key and locale without writing to either source';

    public function handle(): int
    {
        $only = $this->option('only');
        try {
            $rows = TranslationHandler::diff(
                from: $this->argument('from'),
                to: $this->argument('to'),
                fromPath: $this->option('from-path'),
                toPath: $this->option('to-path'),
                locales: $this->option('locales'),
                fileNames: $this->option('file-names'),
                only: $only === null ? [] : array_map('trim', explode(',', $only)),
            );
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }

        if ($this->option('json')) {
            $this->output->writeln(json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);
        } else {
            $this->table(['Status', 'Key', 'Locale', 'From', 'To'], $rows);
        }

        return $rows === [] ? self::SUCCESS : self::FAILURE;
    }
}
