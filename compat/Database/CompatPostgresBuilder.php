<?php

namespace Laravel\Ai\Compat\Database;

use Illuminate\Database\Schema\PostgresBuilder;

class CompatPostgresBuilder extends PostgresBuilder
{
    /**
     * Ensure the pgvector extension exists on the PostgreSQL connection.
     */
    public function ensureVectorExtensionExists(): void
    {
        $this->connection->statement('CREATE EXTENSION IF NOT EXISTS vector');
    }
}
