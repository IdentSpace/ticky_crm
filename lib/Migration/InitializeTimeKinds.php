<?php

namespace OCA\TickyCRM\Migration;

use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

class InitializeTimeKinds implements IRepairStep {
    public function __construct(private IDBConnection $db) {}

    public function getName(): string {
        return 'Initialize Ticky CRM time kinds';
    }

    public function run(IOutput $output): void {
        foreach (['attendance', 'activity', 'break'] as $kind) {
            $this->db->insertIgnoreConflict('ticky_time_kinds', ['id' => $kind, 'base_kind' => $kind]);
        }
    }
}
