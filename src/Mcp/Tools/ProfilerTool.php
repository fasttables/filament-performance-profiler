<?php

namespace FastTables\PerformanceProfiler\Mcp\Tools;

use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

/**
 * A tool whose expected failures ("nothing measured yet") are answers the agent can act on,
 * not protocol errors.
 */
abstract class ProfilerTool extends Tool
{
    /** @return array<string, mixed>|string */
    abstract protected function result(Request $request): array|string;

    public function handle(Request $request): Response|ResponseFactory
    {
        try {
            $result = $this->result($request);
        } catch (InvalidArgumentException $e) {
            return Response::error($e->getMessage());
        }

        return is_string($result) ? Response::text($result) : Response::structured($result);
    }

    protected function string(Request $request, string $key): ?string
    {
        $value = $request->get($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
