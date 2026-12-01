<?php
namespace OCA\TickyCRM\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version0019Date20261201 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        $schema = $schemaClosure();

        if (!$schema->hasTable('ticky_import_sources')) {
            $sources = $schema->createTable('ticky_import_sources');
            $sources->addColumn('id', 'string', ['length' => 64, 'notnull' => true]);
            $sources->addColumn('name', 'string', ['length' => 120, 'notnull' => true]);
            $sources->addColumn('token_hash', 'string', ['length' => 64, 'notnull' => false]);
            $sources->setPrimaryKey(['id']);
            $sources->addUniqueIndex(['token_hash'], 'ticky_import_token_uidx');
        }

        if (!$schema->hasTable('ticky_export_targets')) {
            $targets = $schema->createTable('ticky_export_targets');
            $targets->addColumn('id', 'string', ['length' => 64, 'notnull' => true]);
            $targets->addColumn('name', 'string', ['length' => 120, 'notnull' => true]);
            $targets->addColumn('base_url', 'string', ['length' => 2048, 'notnull' => true]);
            $targets->addColumn('encrypted_token', 'text', ['notnull' => true]);
            $targets->setPrimaryKey(['id']);
        }

        $entries = $schema->getTable('ticky_time_entries');
        if ($entries->hasColumn('cost_center')) {
            $entries->dropColumn('cost_center');
        }
        if (!$entries->hasColumn('source_instance_id')) {
            $entries->addColumn('source_instance_id', 'string', ['length' => 64, 'notnull' => false]);
        }
        if (!$entries->hasColumn('external_id')) {
            $entries->addColumn('external_id', 'integer', ['unsigned' => true, 'notnull' => false]);
        }
        if (!$entries->hasIndex('ticky_time_source_uidx')) {
            $entries->addUniqueIndex(['source_instance_id', 'external_id'], 'ticky_time_source_uidx');
        }
        if (!$entries->hasColumn('imported_at')) {
            $entries->addColumn('imported_at', 'datetime', ['notnull' => false]);
        }
        if (!$entries->hasColumn('last_import_update_at')) {
            $entries->addColumn('last_import_update_at', 'datetime', ['notnull' => false]);
        }
        if (!$entries->hasColumn('reviewed_at')) {
            $entries->addColumn('reviewed_at', 'datetime', ['notnull' => false]);
        }
        if (!$entries->hasColumn('import_assignment_overridden')) {
            // Nextcloud 32 requires nullable Boolean columns. Only true marks a manual assignment.
            $entries->addColumn('import_assignment_overridden', 'boolean', ['notnull' => false]);
        }
        if (!$entries->hasColumn('external_person_name')) {
            $entries->addColumn('external_person_name', 'string', ['length' => 255, 'notnull' => false]);
        }

        if (!$schema->hasTable('ticky_project_mappings')) {
            $mappings = $schema->createTable('ticky_project_mappings');
            $mappings->addColumn('source_instance_id', 'string', ['length' => 64, 'notnull' => true]);
            $mappings->addColumn('external_project_id', 'integer', ['unsigned' => true, 'notnull' => true]);
            $mappings->addColumn('internal_project_id', 'integer', ['unsigned' => true, 'notnull' => true]);
            $mappings->addColumn('preferred_client_id', 'integer', ['unsigned' => true, 'notnull' => false]);
            $mappings->setPrimaryKey(['source_instance_id', 'external_project_id']);
            $mappings->addIndex(['internal_project_id'], 'ticky_pm_project_idx');
            $mappings->addIndex(['preferred_client_id'], 'ticky_pm_client_idx');
            $mappings->addForeignKeyConstraint(
                $schema->getTable('ticky_projects'),
                ['internal_project_id'],
                ['id'],
                ['onDelete' => 'CASCADE'],
                'ticky_pm_project_fk',
            );
            $mappings->addForeignKeyConstraint(
                $schema->getTable('ticky_clients'),
                ['preferred_client_id'],
                ['id'],
                ['onDelete' => 'SET NULL'],
                'ticky_pm_client_fk',
            );
        }

        if (!$schema->hasTable('ticky_time_entry_exports')) {
            $exports = $schema->createTable('ticky_time_entry_exports');
            $exports->addColumn('time_entry_id', 'integer', ['unsigned' => true, 'notnull' => true]);
            $exports->addColumn('target_instance_id', 'string', ['length' => 64, 'notnull' => true]);
            $exports->addColumn('confirmed_payload_hash', 'string', ['length' => 64, 'notnull' => false]);
            $exports->addColumn('confirmed_at', 'datetime', ['notnull' => false]);
            $exports->addColumn('last_attempt_at', 'datetime', ['notnull' => false]);
            $exports->addColumn('last_error', 'text', ['notnull' => false]);
            $exports->setPrimaryKey(['time_entry_id', 'target_instance_id']);
            $exports->addForeignKeyConstraint(
                $entries,
                ['time_entry_id'],
                ['id'],
                ['onDelete' => 'CASCADE'],
                'ticky_tee_entry_fk',
            );
        }

        if (!$schema->hasTable('ticky_time_export_rules')) {
            $rules = $schema->createTable('ticky_time_export_rules');
            $rules->addColumn('id', 'integer', ['unsigned' => true, 'autoincrement' => true, 'notnull' => true]);
            $rules->addColumn('client_id', 'integer', ['unsigned' => true, 'notnull' => true]);
            $rules->addColumn('project_id', 'integer', ['unsigned' => true, 'notnull' => true]);
            $rules->addColumn('target_instance_id', 'string', ['length' => 64, 'notnull' => true]);
            $rules->setPrimaryKey(['id']);
            $rules->addUniqueIndex(['client_id', 'project_id', 'target_instance_id'], 'ticky_ter_rule_uidx');
            $rules->addIndex(['project_id'], 'ticky_ter_project_idx');
            $rules->addForeignKeyConstraint(
                $schema->getTable('ticky_clients'),
                ['client_id'],
                ['id'],
                ['onDelete' => 'CASCADE'],
                'ticky_ter_client_fk',
            );
            $rules->addForeignKeyConstraint(
                $schema->getTable('ticky_projects'),
                ['project_id'],
                ['id'],
                ['onDelete' => 'CASCADE'],
                'ticky_ter_project_fk',
            );
        }

        if (!$schema->hasTable('ticky_time_import_queue')) {
            $queue = $schema->createTable('ticky_time_import_queue');
            $queue->addColumn('source_instance_id', 'string', ['length' => 64, 'notnull' => true]);
            $queue->addColumn('external_id', 'integer', ['unsigned' => true, 'notnull' => true]);
            $queue->addColumn('external_project_id', 'integer', ['unsigned' => true, 'notnull' => true]);
            $queue->addColumn('payload', 'text', ['notnull' => true]);
            $queue->addColumn('received_at', 'datetime', ['notnull' => true]);
            $queue->setPrimaryKey(['source_instance_id', 'external_id']);
            $queue->addIndex(['source_instance_id', 'external_project_id'], 'ticky_tiq_project_idx');
        }

        return $schema;
    }
}
