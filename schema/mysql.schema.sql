-- A plan has groups, which can be nested, elements and connections.
-- A connection to a group ends at its frame, so it stands for the whole group.
-- As in Icinga: names for people compare without case, all else exactly, e.g. host names.

CREATE TABLE plan (
  id int unsigned NOT NULL AUTO_INCREMENT,
  name varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  worst enum('n', 'y') NOT NULL DEFAULT 'y',
  focus enum('n', 'y') NOT NULL DEFAULT 'n',
  highlight enum('n', 'y') NOT NULL DEFAULT 'y',
  line_style enum('curved', 'straight', 'angular') NOT NULL DEFAULT 'curved',
  direction enum('right', 'down') NOT NULL DEFAULT 'right',
  collapse text DEFAULT NULL COMMENT 'comma-separated ids of the collapsed groups, null for none',

  PRIMARY KEY (id),
  UNIQUE KEY idx_plan_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE element_group (
  id int unsigned NOT NULL AUTO_INCREMENT,
  plan_id int unsigned NOT NULL,
  parent_id int unsigned DEFAULT NULL,
  label varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  icon varchar(64) DEFAULT NULL,

  PRIMARY KEY (id),
  CONSTRAINT fk_element_group_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE,
  CONSTRAINT fk_element_group_parent FOREIGN KEY (parent_id) REFERENCES element_group (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE element (
  id int unsigned NOT NULL AUTO_INCREMENT,
  plan_id int unsigned NOT NULL,
  group_id int unsigned DEFAULT NULL,
  type varchar(64) DEFAULT NULL COMMENT 'of an extension, null for an element of the module',
  label varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  icon varchar(64) DEFAULT NULL,
  shape varchar(64) NOT NULL DEFAULT 'box' COMMENT 'how it is drawn, one of the module or of an extension',
  host varchar(255) DEFAULT NULL,
  show_address enum('n', 'y') NOT NULL DEFAULT 'n' COMMENT 'the address of its host under its label',
  trend varchar(8) DEFAULT NULL COMMENT 'like 30m, 1h or 1d, without no trend',
  trend_max double DEFAULT NULL COMMENT 'top of the scale, without the max of the performance data',

  PRIMARY KEY (id),
  CONSTRAINT fk_element_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE,
  CONSTRAINT fk_element_group FOREIGN KEY (group_id) REFERENCES element_group (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE connection (
  id int unsigned NOT NULL AUTO_INCREMENT,
  plan_id int unsigned NOT NULL,
  from_id int unsigned DEFAULT NULL,
  from_group_id int unsigned DEFAULT NULL,
  to_id int unsigned DEFAULT NULL,
  to_group_id int unsigned DEFAULT NULL,
  label varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  service varchar(512) DEFAULT NULL COMMENT 'its state colors the line, as host!service',
  trend varchar(8) DEFAULT NULL,
  trend_max double DEFAULT NULL,

  PRIMARY KEY (id),
  CONSTRAINT fk_connection_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE,
  CONSTRAINT fk_connection_from FOREIGN KEY (from_id) REFERENCES element (id) ON DELETE CASCADE,
  CONSTRAINT fk_connection_to FOREIGN KEY (to_id) REFERENCES element (id) ON DELETE CASCADE,
  CONSTRAINT fk_connection_from_group FOREIGN KEY (from_group_id) REFERENCES element_group (id) ON DELETE CASCADE,
  CONSTRAINT fk_connection_to_group FOREIGN KEY (to_group_id) REFERENCES element_group (id) ON DELETE CASCADE,
  -- Each end is an element or a group
  CONSTRAINT ck_connection_from CHECK ((from_id IS NULL) <> (from_group_id IS NULL)),
  CONSTRAINT ck_connection_to CHECK ((to_id IS NULL) <> (to_group_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- The performance data an element or connection shows: one row per value, or per service for all its values
CREATE TABLE shown_value (
  id int unsigned NOT NULL AUTO_INCREMENT,
  element_id int unsigned DEFAULT NULL,
  connection_id int unsigned DEFAULT NULL,
  place varchar(16) NOT NULL COMMENT 'info above an element, table in its box or at a connection, or trend',
  host varchar(255) NOT NULL,
  service varchar(255) NOT NULL,
  label varchar(255) DEFAULT NULL COMMENT 'performance data label, without all of the service',

  PRIMARY KEY (id),
  CONSTRAINT fk_shown_value_element FOREIGN KEY (element_id) REFERENCES element (id) ON DELETE CASCADE,
  CONSTRAINT fk_shown_value_connection FOREIGN KEY (connection_id) REFERENCES connection (id) ON DELETE CASCADE,
  -- Each is of an element or a connection
  CONSTRAINT ck_shown_value_owner CHECK ((element_id IS NULL) <> (connection_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Where the elements are in a view of a plan: its direction and collapsed groups, see topology.js
CREATE TABLE layout (
  plan_id int unsigned NOT NULL,
  view varchar(255) NOT NULL,
  positions mediumtext NOT NULL COMMENT 'JSON, the position of each node by its id',

  PRIMARY KEY (plan_id, view),
  CONSTRAINT fk_layout_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- A plan at some time, to jump back to it, see Snapshot.php
CREATE TABLE snapshot (
  id int unsigned NOT NULL AUTO_INCREMENT,
  plan_id int unsigned NOT NULL,
  ctime bigint unsigned NOT NULL COMMENT 'Unix time in milliseconds',
  username varchar(254) COLLATE utf8mb4_unicode_ci NOT NULL,
  session varchar(64) NOT NULL DEFAULT '',
  content mediumtext NOT NULL COMMENT 'JSON, the rows of the plan by table',

  PRIMARY KEY (id),
  KEY idx_snapshot_plan (plan_id),
  CONSTRAINT fk_snapshot_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Other modules can extend the plans. What they store for a plan, element, group or connection is kept here, so it
-- is copied and deleted with the plan and part of its snapshots.
CREATE TABLE extension_setting (
  id int unsigned NOT NULL AUTO_INCREMENT,
  plan_id int unsigned DEFAULT NULL,
  element_id int unsigned DEFAULT NULL,
  group_id int unsigned DEFAULT NULL,
  connection_id int unsigned DEFAULT NULL,
  module varchar(64) NOT NULL COMMENT 'the name of the module that extends',
  settings mediumtext NOT NULL COMMENT 'JSON, only that module knows what is in it',

  PRIMARY KEY (id),
  UNIQUE KEY idx_extension_setting_plan (plan_id, module),
  UNIQUE KEY idx_extension_setting_element (element_id, module),
  UNIQUE KEY idx_extension_setting_group (group_id, module),
  UNIQUE KEY idx_extension_setting_connection (connection_id, module),
  CONSTRAINT fk_extension_setting_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE,
  CONSTRAINT fk_extension_setting_element FOREIGN KEY (element_id) REFERENCES element (id) ON DELETE CASCADE,
  CONSTRAINT fk_extension_setting_group FOREIGN KEY (group_id) REFERENCES element_group (id) ON DELETE CASCADE,
  CONSTRAINT fk_extension_setting_connection FOREIGN KEY (connection_id) REFERENCES connection (id) ON DELETE CASCADE,
  -- Each is of one plan, element, group or connection
  CONSTRAINT ck_extension_setting_owner CHECK (
    (plan_id IS NOT NULL) + (element_id IS NOT NULL) + (group_id IS NOT NULL) + (connection_id IS NOT NULL) = 1
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- What undo and redo go back to in the edit mode, see Snapshot.php
CREATE TABLE undo_step (
  id int unsigned NOT NULL AUTO_INCREMENT,
  plan_id int unsigned NOT NULL,
  ctime bigint unsigned NOT NULL COMMENT 'Unix time in milliseconds',
  session varchar(64) NOT NULL COMMENT 'the edit session, only that one can undo it',
  redo enum('n', 'y') NOT NULL DEFAULT 'n',
  content mediumtext NOT NULL COMMENT 'JSON, the rows of the plan by table, as in snapshot',

  PRIMARY KEY (id),
  KEY idx_undo_step_plan (plan_id),
  CONSTRAINT fk_undo_step_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- The pictures users upload in fields of extensions, see Picture.php. The settings, snapshots and steps have only the id.
CREATE TABLE picture (
  plan_id int unsigned NOT NULL,
  id varchar(64) NOT NULL COMMENT 'the SHA-256 of the file',
  type varchar(32) NOT NULL COMMENT 'like image/png',
  content mediumtext NOT NULL COMMENT 'the file as Base64',

  PRIMARY KEY (plan_id, id),
  KEY idx_picture_id (id),
  CONSTRAINT fk_picture_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- The version of the schema, for Configuration > Migrations
CREATE TABLE topology_schema (
  id int unsigned NOT NULL AUTO_INCREMENT,
  version varchar(64) NOT NULL,
  timestamp bigint unsigned NOT NULL,
  success enum('n', 'y') DEFAULT NULL,
  reason text DEFAULT NULL,

  PRIMARY KEY (id),
  UNIQUE KEY idx_topology_schema_version (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

INSERT INTO topology_schema (version, timestamp, success)
  VALUES ('1.0.0', UNIX_TIMESTAMP() * 1000, 'y');
