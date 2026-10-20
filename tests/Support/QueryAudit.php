<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

class QueryAudit
{
    public array $queries = [];
    private bool $active = true;

    public function __construct()
    {
        DB::listen(function ($event) {
            if ($this->active) { $this->queries[] = $event->sql; }
        });
    }

    public function stop(): void { $this->active = false; }
    public function selects(): int { return count(array_filter($this->queries, fn ($sql) => preg_match('/^\s*select\b/i', $sql))); }
    public function writes(): array { return array_values(array_filter($this->queries, fn ($sql) => preg_match('/^\s*(insert|update|delete|replace)\b/i', $sql))); }
}
