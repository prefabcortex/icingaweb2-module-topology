# Installation

## Requirements

* PHP >= 8.2
* Icinga Web >= 2.12.5
* [Icinga DB Web](https://github.com/Icinga/icingadb-web) >= 1.5.0, set up and enabled
* [Icinga PHP Library](https://github.com/Icinga/icinga-php-library) >= 1.2.0 (installed with Icinga Web)
* A database for the plans: MySQL >= 8.0, MariaDB >= 10.2.2 or PostgreSQL >= 9.6
* Optional: the [Graphite module](https://github.com/Icinga/icingaweb2-module-graphite), configured, for trends.
  Users need its permission `module/graphite`. Without it, trends are not shown.

## Module

Put the module into the module directory of Icinga Web, the directory must be called `topology`:

```
cd /usr/share/icingaweb2/modules
git clone https://github.com/prefabcortex/icingaweb2-module-topology.git topology
icingacli module enable topology
```

## Database

The plans are stored in their own database, not in that of Icinga DB. Create it and a user. For MySQL or MariaDB:

```
CREATE DATABASE topology CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'topology'@'localhost' IDENTIFIED BY 'secret';
GRANT ALL ON topology.* TO 'topology'@'localhost';
```

For PostgreSQL:

```
CREATE USER topology WITH PASSWORD 'secret';
CREATE DATABASE topology OWNER topology;
```

Then create the tables with the schema of the module. For MySQL or MariaDB:

```
mysql -u topology -p topology < /usr/share/icingaweb2/modules/topology/schema/mysql.schema.sql
```

For PostgreSQL:

```
psql -h localhost -U topology topology < /usr/share/icingaweb2/modules/topology/schema/pgsql.schema.sql
```

In Icinga Web, go to Configuration > Application > Resources and create an SQL database resource with this database
and user. If you name it `topology`, that's all. Otherwise choose it under Configuration > Modules > topology >
Database. This writes `/etc/icingaweb2/modules/topology/config.ini`:

```
[database]
resource = "my_resource"
```

After an update of the module, changes to the tables show up under Configuration > Migrations. Run them there.

Who may see and edit the plans is set in the roles, see [Permissions](02-Permissions.md).
