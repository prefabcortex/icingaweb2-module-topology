<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Common;

use Icinga\Application\Config;
use Icinga\Data\ResourceFactory;
use Icinga\Exception\ConfigurationError;
use ipl\Sql\Config as SqlConfig;
use ipl\Sql\Connection;
use PDO;

/**
 * The database with the plans: the resource "topology", or the one set in config.ini
 */
final class Database
{
    private static ?Connection $db = null;

    public static function resource(): string
    {
        $resource = Config::module('topology')->get('database', 'resource');

        return is_string($resource) ? $resource : 'topology';
    }

    public static function isConfigured(): bool
    {
        return ResourceFactory::getResourceConfigs('db')->hasSection(self::resource());
    }

    /**
     * @throws ConfigurationError If the resource does not exist
     */
    public static function get(): Connection
    {
        // Our own error, Icinga DB Web would show its own setup page for a missing resource
        if (! self::isConfigured()) {
            throw new ConfigurationError(
                'The database resource "%s" of the topology module does not exist',
                self::resource()
            );
        }

        return self::$db ??= new Connection(self::config());
    }

    /**
     * The resource, with what Icinga's own modules set for their databases
     */
    private static function config(): SqlConfig
    {
        $config = new SqlConfig(ResourceFactory::getResourceConfig(self::resource()));
        if ($config->db === 'mysql') {
            if ($config->charset === '') {
                $config->charset = 'utf8mb4';
            }

            $config->options[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET SESSION SQL_MODE='STRICT_TRANS_TABLES"
                . ",NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'";
        }

        return $config;
    }
}
