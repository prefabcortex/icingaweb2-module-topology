<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\ProvidedHook;

use Icinga\Application\Hook\Common\DbMigrationStep;
use Icinga\Application\Hook\DbMigrationHook;
use Icinga\Application\Logger;
use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Model\Schema;
use ipl\Orm\Query;
use ipl\Sql\Connection;
use Throwable;

/**
 * Updates the tables from schema/*-upgrades in Configuration > Migrations
 */
final class DbMigration extends DbMigrationHook
{
    protected ?string $translationDomain = 'topology';

    public function getName(): string
    {
        return $this->translate('Topology');
    }

    /**
     * @return array<string, string>
     */
    public function providedDescriptions(): array
    {
        return [];
    }

    /**
     * @return DbMigrationStep[]
     */
    public function getMigrations(): array
    {
        try {
            return parent::getMigrations();
        } catch (Throwable $throwable) {
            // Without our database, e.g. before its resource is set up, the page would fail for all migrations
            Logger::error('Failed to load the migrations of the topology module: %s', $throwable->getMessage());

            return [];
        }
    }

    public function getVersion(): string
    {
        if ($this->version === null) {
            // Without the table, the schema is not imported yet
            $this->version = '0.0.0';
            if (self::tableExists($this->getDb(), 'topology_schema')) {
                $schemas = $this->getSchemaQuery()->columns(['version', 'success'])->orderBy('id', SORT_DESC);
                foreach ($schemas as $schema) {
                    if ($schema->success) {
                        $this->version = $schema->version;

                        break;
                    }
                }
            }
        }

        return $this->version;
    }

    public function getDb(): Connection
    {
        return Database::get();
    }

    /**
     * @return Query<Schema>
     */
    protected function getSchemaQuery(): Query
    {
        return Schema::on($this->getDb());
    }
}
