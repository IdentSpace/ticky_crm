<?php

namespace OCA\TickyCRM\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version0012Date20261130 extends SimpleMigrationStep {
    public function __construct(private IDBConnection $db) {}

    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        $schema = $schemaClosure();
        $this->addProjects($schema);
        $this->addKindsAndCategories($schema);
        $this->addTimeEntries($schema);
        return $schema;
    }

    private function addProjects(ISchemaWrapper $schema): void {
        if (!$schema->hasTable('ticky_projects')) {
            $projects = $schema->createTable('ticky_projects');
            $projects->addColumn('id', 'integer', ['unsigned' => true, 'autoincrement' => true, 'notnull' => true]);
            $projects->addColumn('number', 'string', ['length' => 64, 'notnull' => true]);
            $projects->addColumn('name', 'string', ['length' => 255, 'notnull' => true]);
            $projects->addColumn('description', 'text', ['notnull' => true]);
            $projects->setPrimaryKey(['id']);
            $projects->addUniqueIndex(['number'], 'ticky_project_number_uidx');
        }

        if (!$schema->hasTable('ticky_project_clients')) {
            $links = $schema->createTable('ticky_project_clients');
            $links->addColumn('project_id', 'integer', ['unsigned' => true, 'notnull' => true]);
            $links->addColumn('client_id', 'integer', ['unsigned' => true, 'notnull' => true]);
            $links->setPrimaryKey(['project_id', 'client_id']);
            $links->addIndex(['client_id'], 'ticky_project_client_idx');
            $links->addForeignKeyConstraint($schema->getTable('ticky_projects'), ['project_id'], ['id'], ['onDelete' => 'CASCADE'], 'ticky_pc_project_fk');
            $links->addForeignKeyConstraint($schema->getTable('ticky_clients'), ['client_id'], ['id'], ['onDelete' => 'CASCADE'], 'ticky_pc_client_fk');
        }
    }

    private function addKindsAndCategories(ISchemaWrapper $schema): void {
        if (!$schema->hasTable('ticky_time_kinds')) {
            $kinds = $schema->createTable('ticky_time_kinds');
            $kinds->addColumn('id', 'string', ['length' => 32, 'notnull' => true]);
            $kinds->addColumn('base_kind', 'string', ['length' => 10, 'notnull' => true]);
            $kinds->addColumn('name', 'string', ['length' => 120, 'notnull' => false]);
            $kinds->setPrimaryKey(['id']);
            $kinds->addUniqueIndex(['name'], 'ticky_time_kind_name_uidx');
        }

        if (!$schema->hasTable('ticky_activity_types')) {
            $categories = $schema->createTable('ticky_activity_types');
            $categories->addColumn('id', 'integer', ['unsigned' => true, 'autoincrement' => true, 'notnull' => true]);
            $categories->addColumn('name', 'string', ['length' => 120, 'notnull' => true]);
            $categories->addColumn('name_key', 'string', ['length' => 120, 'notnull' => true]);
            $categories->setPrimaryKey(['id']);
        }
        $categories = $schema->getTable('ticky_activity_types');
        if (!$categories->hasColumn('kind_id')) {
            $categories->addColumn('kind_id', 'string', ['length' => 32, 'notnull' => false]);
            if ($categories->hasIndex('ticky_activity_name_uidx')) {
                $categories->dropIndex('ticky_activity_name_uidx');
            }
            $categories->addUniqueIndex(['kind_id', 'name_key'], 'ticky_category_kind_name_uidx');
            $categories->addForeignKeyConstraint($schema->getTable('ticky_time_kinds'), ['kind_id'], ['id'], [], 'ticky_category_kind_fk');
        }
    }

    private function addTimeEntries(ISchemaWrapper $schema): void {
        if (!$schema->hasTable('ticky_time_entries')) {
            $entries = $schema->createTable('ticky_time_entries');
            $entries->addColumn('id', 'integer', ['unsigned' => true, 'autoincrement' => true, 'notnull' => true]);
            $entries->addColumn('client_id', 'integer', ['unsigned' => true, 'notnull' => false]);
            $entries->addColumn('user_id', 'string', ['length' => 64, 'notnull' => true]);
            $entries->addColumn('work_date', 'string', ['length' => 10, 'notnull' => true]);
            $entries->addColumn('minutes', 'integer', ['unsigned' => true, 'notnull' => true]);
            $entries->addColumn('description', 'string', ['length' => 255, 'notnull' => true]);
            $entries->setPrimaryKey(['id']);
            $entries->addIndex(['client_id', 'work_date'], 'ticky_time_client_date_idx');
            $entries->addForeignKeyConstraint($schema->getTable('ticky_clients'), ['client_id'], ['id'], ['onDelete' => 'CASCADE'], 'ticky_time_client_fk');
        }

        $entries = $schema->getTable('ticky_time_entries');
        if (!$entries->hasColumn('project_id')) {
            $entries->addColumn('project_id', 'integer', ['unsigned' => true, 'notnull' => false]);
            $entries->addIndex(['project_id'], 'ticky_time_project_idx');
            $entries->addForeignKeyConstraint($schema->getTable('ticky_projects'), ['project_id'], ['id'], ['onDelete' => 'SET NULL'], 'ticky_time_project_fk');
        }
        if (!$entries->hasColumn('kind')) {
            $entries->getColumn('client_id')->setNotnull(false);
            $entries->addColumn('kind', 'string', ['length' => 10, 'default' => 'activity', 'notnull' => true]);
            $entries->addColumn('started_at', 'string', ['length' => 20, 'notnull' => false]);
            $entries->addColumn('ended_at', 'string', ['length' => 20, 'notnull' => false]);
            $entries->addColumn('time_zone', 'string', ['length' => 64, 'notnull' => false]);
        }
        if (!$entries->hasColumn('timer_worker')) {
            $entries->addColumn('cost_center', 'string', ['length' => 128, 'notnull' => false]);
            $entries->addColumn('timer_worker', 'string', ['length' => 64, 'notnull' => false]);
            $entries->addColumn('stopped_at', 'string', ['length' => 20, 'notnull' => false]);
            $entries->addUniqueIndex(['timer_worker'], 'ticky_time_timer_worker');
        }
        if (!$entries->hasColumn('activity_type_id')) {
            $entries->addColumn('activity_type_id', 'integer', ['unsigned' => true, 'notnull' => false]);
            $entries->addIndex(['activity_type_id'], 'ticky_time_activity_idx');
            $entries->addForeignKeyConstraint($schema->getTable('ticky_activity_types'), ['activity_type_id'], ['id'], ['onDelete' => 'SET NULL'], 'ticky_time_activity_fk');
        }
        if (!$entries->hasColumn('kind_id')) {
            $entries->addColumn('kind_id', 'string', ['length' => 32, 'notnull' => false]);
            $entries->addIndex(['kind_id'], 'ticky_time_kind_idx');
            $entries->addForeignKeyConstraint($schema->getTable('ticky_time_kinds'), ['kind_id'], ['id'], [], 'ticky_time_kind_fk');
        }
    }

    public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
        $query = $this->db->getQueryBuilder();
        $result = $query->select('id')->from('ticky_time_kinds')->executeQuery();
        try {
            $existing = array_column($result->fetchAll(), 'id');
        } finally {
            $result->closeCursor();
        }
        foreach (['attendance', 'activity', 'break'] as $id) {
            if (in_array($id, $existing, true)) {
                continue;
            }
            $query = $this->db->getQueryBuilder();
            $query->insert('ticky_time_kinds')->values([
                'id' => $query->createNamedParameter($id),
                'base_kind' => $query->createNamedParameter($id),
            ])->executeStatement();
        }
        $query = $this->db->getQueryBuilder();
        $query->update('ticky_activity_types')->set('kind_id', $query->createNamedParameter('activity'))
            ->where($query->expr()->isNull('kind_id'))->executeStatement();
    }
}
