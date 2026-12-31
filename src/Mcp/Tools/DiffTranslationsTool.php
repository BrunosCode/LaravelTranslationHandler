<?php

namespace BrunosCode\TranslationHandler\Mcp\Tools;

use BrunosCode\TranslationHandler\Data\TranslationOptions;
use BrunosCode\TranslationHandler\Facades\TranslationHandler;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class DiffTranslationsTool extends Tool
{
    protected string $description = 'Compare two configured translation sources by key and locale without writing either source.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->enum(TranslationOptions::TYPES)->required(),
            'to' => $schema->string()->enum(TranslationOptions::TYPES)->required(),
            'locales' => $schema->array()->items($schema->string()),
            'fileNames' => $schema->array()->items($schema->string()),
            'only' => $schema->array()->items($schema->string()->enum(['added', 'changed', 'removed'])),
        ];
    }

    public function handle(Request $request): Response
    {
        try {
            $locales = $request->get('locales') ?? [];
            $files = $request->get('fileNames') ?? [];
            $options = TranslationHandler::getOptions();
            if (array_diff($locales, $options->locales) || array_diff($files, $options->fileNames)) {
                return Response::error('Use only configured locales and file names.');
            }

            $rows = TranslationHandler::diff(
                from: $request->get('from'),
                to: $request->get('to'),
                locales: $locales,
                fileNames: $files,
                only: $request->get('only') ?? [],
            );

            return Response::text(json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } catch (\Throwable $exception) {
            return Response::error('Failed to compare translations: '.$exception->getMessage());
        }
    }
}
