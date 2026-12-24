-- A plan has groups, which can be nested, elements and connections.
-- A connection to a group ends at its frame, so it stands for the whole group.
-- Same as mysql.schema.sql. PostgreSQL makes no index for a foreign key by itself, so they are here.

CREATE TABLE plan (
  id serial NOT NULL,
  name varchar(255) NOT NULL,
  worst char(1) NOT NULL DEFAULT 'y' CHECK (worst IN ('n', 'y')),
  focus char(1) NOT NULL DEFAULT 'n' CHECK (focus IN ('n', 'y')),
  highlight char(1) NOT NULL DEFAULT 'y' CHECK (highlight IN ('n', 'y')),
  line_style varchar(8) NOT NULL DEFAULT 'curved' CHECK (line_style IN ('curved', 'straight', 'angular')),
  direction varchar(8) NOT NULL DEFAULT 'right' CHECK (direction IN ('right', 'down')),
  collapse text DEFAULT NULL, -- comma-separated ids of the collapsed groups, null for none

  CONSTRAINT pk_plan PRIMARY KEY (id),
  CONSTRAINT idx_plan_name UNIQUE (name)
);

CREATE TABLE element_group (
  id serial NOT NULL,
  plan_id integer NOT NULL,
  parent_id integer DEFAULT NULL,
  label varchar(255) NOT NULL,
  icon varchar(64) DEFAULT NULL,

  CONSTRAINT pk_element_group PRIMARY KEY (id),
  CONSTRAINT fk_element_group_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE,
  CONSTRAINT fk_element_group_parent FOREIGN KEY (parent_id) REFERENCES element_group (id) ON DELETE SET NULL
);

CREATE INDEX idx_element_group_plan ON element_group (plan_id);
CREATE INDEX idx_element_group_parent ON element_group (parent_id);

CREATE TABLE element (
  id serial NOT NULL,
  plan_id integer NOT NULL,
  group_id integer DEFAULT NULL,
  type varchar(64) DEFAULT NULL, -- of an extension, null for an element of the module
  label varchar(255) NOT NULL,
  icon varchar(64) DEFAULT NULL,
  shape varchar(64) NOT NULL DEFAULT 'box', -- how it is drawn, one of the module or of an extension
  host varchar(255) DEFAULT NULL,
  -- The address of its host under its label
  show_address char(1) NOT NULL DEFAULT 'n' CHECK (show_address IN ('n', 'y')),
  trend varchar(8) DEFAULT NULL, -- like 30m, 1h or 1d, without no trend
  trend_max double precision DEFAULT NULL, -- top of the scale, without the max of the performance data

  CONSTRAINT pk_element PRIMARY KEY (id),
  CONSTRAINT fk_element_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE,
  CONSTRAINT fk_element_group FOREIGN KEY (group_id) REFERENCES element_group (id) ON DELETE SET NULL
);

CREATE INDEX idx_element_plan ON element (plan_id);
CREATE INDEX idx_element_group ON element (group_id);

CREATE TABLE connection (
  id serial NOT NULL,
  plan_id integer NOT NULL,
  from_id integer DEFAULT NULL,
  from_group_id integer DEFAULT NULL,
  to_id integer DEFAULT NULL,
  to_group_id integer DEFAULT NULL,
  label varchar(255) DEFAULT NULL,
  service varchar(512) DEFAULT NULL, -- its state colors the line, as host!service
  trend varchar(8) DEFAULT NULL,
  trend_max double precision DEFAULT NULL,

  CONSTRAINT pk_connection PRIMARY KEY (id),
  CONSTRAINT fk_connection_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE,
  CONSTRAINT fk_connection_from FOREIGN KEY (from_id) REFERENCES element (id) ON DELETE CASCADE,
  CONSTRAINT fk_connection_to FOREIGN KEY (to_id) REFERENCES element (id) ON DELETE CASCADE,
  CONSTRAINT fk_connection_from_group FOREIGN KEY (from_group_id) REFERENCES element_group (id) ON DELETE CASCADE,
  CONSTRAINT fk_connection_to_group FOREIGN KEY (to_group_id) REFERENCES element_group (id) ON DELETE CASCADE,
  -- Each end is an element or a group
  CONSTRAINT ck_connection_from CHECK ((from_id IS NULL) <> (from_group_id IS NULL)),
  CONSTRAINT ck_connection_to CHECK ((to_id IS NULL) <> (to_group_id IS NULL))
);

CREATE INDEX idx_connection_plan ON connection (plan_id);
CREATE INDEX idx_connection_from ON connection (from_id);
CREATE INDEX idx_connection_to ON connection (to_id);
CREATE INDEX idx_connection_from_group ON connection (from_group_id);
CREATE INDEX idx_connection_to_group ON connection (to_group_id);

-- The performance data an element or connection shows: one row per value, or per service for all its values
CREATE TABLE shown_value (
  id serial NOT NULL,
  element_id integer DEFAULT NULL,
  connection_id integer DEFAULT NULL,
  place varchar(16) NOT NULL, -- info above an element, table in its box or at a connection, or trend
  host varchar(255) NOT NULL,
  service varchar(255) NOT NULL,
  label varchar(255) DEFAULT NULL, -- performance data label, without all of the service

  CONSTRAINT pk_shown_value PRIMARY KEY (id),
  CONSTRAINT fk_shown_value_element FOREIGN KEY (element_id) REFERENCES element (id) ON DELETE CASCADE,
  CONSTRAINT fk_shown_value_connection FOREIGN KEY (connection_id) REFERENCES connection (id) ON DELETE CASCADE,
  -- Each is of an element or a connection
  CONSTRAINT ck_shown_value_owner CHECK ((element_id IS NULL) <> (connection_id IS NULL))
);

CREATE INDEX idx_shown_value_element ON shown_value (element_id);
CREATE INDEX idx_shown_value_connection ON shown_value (connection_id);

-- Where the elements are in a view of a plan: its direction and collapsed groups, see topology.js
CREATE TABLE layout (
  plan_id integer NOT NULL,
  view varchar(255) NOT NULL,
  positions text NOT NULL, -- JSON, the position of each node by its id

  CONSTRAINT pk_layout PRIMARY KEY (plan_id, view),
  CONSTRAINT fk_layout_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE
);

-- A plan at some time, to jump back to it, see Snapshot.php
CREATE TABLE snapshot (
  id serial NOT NULL,
  plan_id integer NOT NULL,
  ctime bigint NOT NULL, -- Unix time in milliseconds
  username varchar(254) NOT NULL,
  session varchar(64) NOT NULL DEFAULT '',
  content text NOT NULL, -- JSON, the rows of the plan by table

  CONSTRAINT pk_snapshot PRIMARY KEY (id),
  CONSTRAINT fk_snapshot_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE
);

CREATE INDEX idx_snapshot_plan ON snapshot (plan_id);

-- Other modules can extend the plans. What they store for a plan, element, group or connection is kept here, so it
-- is copied and deleted with the plan and part of its snapshots.
CREATE TABLE extension_setting (
  id serial NOT NULL,
  plan_id integer DEFAULT NULL,
  element_id integer DEFAULT NULL,
  group_id integer DEFAULT NULL,
  connection_id integer DEFAULT NULL,
  module varchar(64) NOT NULL, -- the name of the module that extends
  settings text NOT NULL, -- JSON, only that module knows what is in it

  CONSTRAINT pk_extension_setting PRIMARY KEY (id),
  CONSTRAINT idx_extension_setting_plan UNIQUE (plan_id, module),
  CONSTRAINT idx_extension_setting_element UNIQUE (element_id, module),
  CONSTRAINT idx_extension_setting_group UNIQUE (group_id, module),
  CONSTRAINT idx_extension_setting_connection UNIQUE (connection_id, module),
  CONSTRAINT fk_extension_setting_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE,
  CONSTRAINT fk_extension_setting_element FOREIGN KEY (element_id) REFERENCES element (id) ON DELETE CASCADE,
  CONSTRAINT fk_extension_setting_group FOREIGN KEY (group_id) REFERENCES element_group (id) ON DELETE CASCADE,
  CONSTRAINT fk_extension_setting_connection FOREIGN KEY (connection_id) REFERENCES connection (id) ON DELETE CASCADE,
  -- Each is of one plan, element, group or connection
  CONSTRAINT ck_extension_setting_owner CHECK (num_nonnulls(plan_id, element_id, group_id, connection_id) = 1)
);

-- What undo and redo go back to in the edit mode, see Snapshot.php
CREATE TABLE undo_step (
  id serial NOT NULL,
  plan_id integer NOT NULL,
  ctime bigint NOT NULL, -- Unix time in milliseconds
  session varchar(64) NOT NULL, -- the edit session, only that one can undo it
  redo varchar(1) NOT NULL DEFAULT 'n' CHECK (redo IN ('n', 'y')),
  content text NOT NULL, -- JSON, the rows of the plan by table, as in snapshot

  CONSTRAINT pk_undo_step PRIMARY KEY (id),
  CONSTRAINT fk_undo_step_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE
);

CREATE INDEX idx_undo_step_plan ON undo_step (plan_id);

-- The pictures users upload in fields of extensions, see Picture.php. The settings, snapshots and steps have only the id.
CREATE TABLE picture (
  plan_id integer NOT NULL,
  id varchar(64) NOT NULL, -- the SHA-256 of the file
  type varchar(32) NOT NULL, -- like image/png
  content text NOT NULL, -- the file as Base64

  CONSTRAINT pk_picture PRIMARY KEY (plan_id, id),
  CONSTRAINT fk_picture_plan FOREIGN KEY (plan_id) REFERENCES plan (id) ON DELETE CASCADE
);

CREATE INDEX idx_picture_id ON picture (id);

-- The version of the schema, for Configuration > Migrations
CREATE TABLE topology_schema (
  id serial NOT NULL,
  version varchar(64) NOT NULL,
  timestamp bigint NOT NULL,
  success char(1) DEFAULT NULL CHECK (success IN ('n', 'y')),
  reason text DEFAULT NULL,

  CONSTRAINT pk_topology_schema PRIMARY KEY (id),
  CONSTRAINT idx_topology_schema_version UNIQUE (version)
);

INSERT INTO topology_schema (version, timestamp, success)
  VALUES ('1.0.0', EXTRACT(EPOCH FROM now()) * 1000, 'y');
