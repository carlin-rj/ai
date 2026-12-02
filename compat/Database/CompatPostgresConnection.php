<?php

namespace Laravel\Ai\Compat\Database;

use Illuminate\Database\PostgresConnection;

class CompatPostgresConnection extends PostgresConnection
{
    /**
     * Get a schema builder instance for the connection.
     */
    public function getSchemaBuilder()
    {
        if ($this->schemaGrammar === null) {
            $this->useDefaultSchemaGrammar();
        }

        return new CompatPostgresBuilder($this);
    }
}
