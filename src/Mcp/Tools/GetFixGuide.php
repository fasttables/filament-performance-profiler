<?php

namespace FastTables\PerformanceProfiler\Mcp\Tools;

use FastTables\PerformanceProfiler\Measurements\Guide;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
#[Description('The fix guide for one stage of a Filament page load, as Markdown: how to confirm the cause, then the fixes in the order to try them, with code. Each finding code from get-measurement (for example "n-plus-one" or "many-rows") is a heading in the guide of its stage. Read it before you change code for that stage.')]
class GetFixGuide extends ProfilerTool
{
    protected function result(Request $request): string
    {
        $stage = strtolower((string) $request->get('stage'));

        return Guide::read($stage)
            ?? throw new InvalidArgumentException('There is no guide for "'.$stage.'". The stages are: '.implode(', ', array_keys(Guide::STAGES)).'.');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'stage' => $schema->string()->enum(array_keys(Guide::STAGES))->description('The stage, as get-measurement names it. For "server" use "php".')->required(),
        ];
    }
}
