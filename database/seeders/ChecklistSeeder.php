<?php

declare(strict_types=1);

use App\Support\Database;
use App\Support\Seeder;

/**
 * The initial checklist template: "IT Lab Standard Checklist v1".
 *
 * The wording is versioned. Editing this file never rewrites history - a
 * change creates version 2 (see docs/03-schema.md, checklist_templates).
 *
 * MLT-04 and MLT-05 are deliberately two separate items, matching open
 * decision Q1 in docs/07-open-questions.md.
 */
return new class extends Seeder {
    /**
     * @return array<int,array{name:string,items:array<int,array{code:string,prompt:string,help:?string,mandatory:bool,damage:bool,response:string}>}>
     */
    private function groups(): array
    {
        return [
            [
                'name'  => 'Computers',
                'items' => [
                    ['code' => 'CMP-01', 'prompt' => 'The number of computers in the Instruction Lab matches the approved inventory.', 'help' => 'Compare the physical count with the latest approved asset list.', 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'CMP-02', 'prompt' => 'Every computer is switched on and boots to the operating system without error.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'CMP-03', 'prompt' => 'The operating system is licensed, updated and free from malware.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'CMP-04', 'prompt' => 'Important user data is backed up as per the university policy.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'CMP-05', 'prompt' => 'Computers are labelled and recorded in the asset register.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                ],
            ],
            [
                'name'  => 'Peripherals and furniture',
                'items' => [
                    ['code' => 'PER-01', 'prompt' => 'Keyboards and mice are working and clean.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'PER-02', 'prompt' => 'Chairs, desks and benches are serviceable and arranged for the class.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'PER-03', 'prompt' => 'The printer or scanner is working and has adequate supplies.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'PER-04', 'prompt' => 'Cables are properly routed, labelled and not a trip hazard.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                ],
            ],
            [
                'name'  => 'Networking',
                'items' => [
                    ['code' => 'NET-01', 'prompt' => 'Network connectivity is working at every workstation.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'NET-02', 'prompt' => 'The wireless access point and the switch are powered on and secured.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'NET-03', 'prompt' => 'The network cabinet, patch panel and switch ports are labelled.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'NET-04', 'prompt' => 'The internet line and UPS remain stable for the whole working period.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                ],
            ],
            [
                'name'  => 'Power and environment',
                'items' => [
                    ['code' => 'PWR-01', 'prompt' => 'The main supply, switches and UPS are working correctly.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'PWR-02', 'prompt' => 'Sockets, extension boards and wiring are safe and undamaged.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'PWR-03', 'prompt' => 'The power backup is charged and tested.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'PWR-04', 'prompt' => 'Air conditioning and the room temperature are controlled.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                ],
            ],
            [
                'name'  => 'Multimedia',
                'items' => [
                    ['code' => 'MLT-01', 'prompt' => 'The multimedia unit powers on and starts without error.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'MLT-02', 'prompt' => 'The projector or display output is visible and clear.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'MLT-03', 'prompt' => 'The audio output is audible and free of distortion.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'MLT-04', 'prompt' => 'Multimedia screen is OK.', 'help' => 'Display/projector screen surface and its connection to the PC are working.', 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'MLT-05', 'prompt' => 'Multimedia equipment is OK.', 'help' => 'Multimedia unit components (audio, speakers, input panel, cabling) are working.', 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                ],
            ],
            [
                'name'  => 'Room and safety',
                'items' => [
                    ['code' => 'ENV-01', 'prompt' => 'The walls, floor and ceiling of the Instruction Lab are in good condition.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'ENV-02', 'prompt' => 'The lighting is adequate and the fittings are intact.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'ENV-03', 'prompt' => 'The Instruction Lab is clean and free of waste.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'SAF-01', 'prompt' => 'The safety board, first aid box and fire extinguisher are present and in date.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                ],
            ],
            [
                'name'  => 'Records',
                'items' => [
                    ['code' => 'GEN-01', 'prompt' => 'The Instruction Lab register is up to date and signed.', 'help' => null, 'mandatory' => true, 'damage' => true, 'response' => 'yes_no'],
                    ['code' => 'GEN-02', 'prompt' => 'Any other issue observed during the inspection is documented.', 'help' => null, 'mandatory' => false, 'damage' => false, 'response' => 'yes_no'],
                ],
            ],
        ];
    }

    public function run(): void
    {
        $code = 'it_lab_standard';
        $version = 1;

        $templateId = Database::fetchValue(
            'SELECT id FROM checklist_templates WHERE code = :code AND version = :version',
            ['code' => $code, 'version' => $version]
        );

        if ($templateId === null) {
            $templateId = Database::insert(
                'INSERT INTO checklist_templates (code, version, name, description, status, is_default, is_system, activated_at, created_at, updated_at)
                 VALUES (:code, :version, :name, :description, \'active\', 1, 1, NOW(6), NOW(6), NOW(6))',
                [
                    'code'        => $code,
                    'version'     => $version,
                    'name'        => 'IT Lab Standard Checklist v1',
                    'description' => 'Default Instruction Lab inspection checklist.',
                ]
            );
        } else {
            $templateId = (int) $templateId;
        }

        $sortOrder = 0;

        foreach ($this->groups() as $group) {
            $sortOrder += 10;

            $groupId = Database::fetchValue(
                'SELECT id FROM checklist_item_groups WHERE template_id = :template_id AND name = :name',
                ['template_id' => $templateId, 'name' => $group['name']]
            );

            if ($groupId === null) {
                $groupId = Database::insert(
                    'INSERT INTO checklist_item_groups (template_id, name, sort_order, created_at, updated_at)
                     VALUES (:template_id, :name, :sort_order, NOW(6), NOW(6))',
                    ['template_id' => $templateId, 'name' => $group['name'], 'sort_order' => $sortOrder]
                );
            } else {
                $groupId = (int) $groupId;
            }

            $itemSort = 0;

            foreach ($group['items'] as $item) {
                $itemSort += 10;

                Database::execute(
                    'INSERT INTO checklist_items (template_id, group_id, code, prompt, help_text, response_type, is_mandatory,
                        requires_damage_on_no, allows_extra_damage, sort_order, is_active, created_at, updated_at)
                     VALUES (:template_id, :group_id, :code, :prompt, :help_text, :response_type, :is_mandatory,
                        :requires_damage_on_no, :allows_extra_damage, :sort_order, 1, NOW(6), NOW(6))
                     ON DUPLICATE KEY UPDATE group_id = VALUES(group_id), prompt = VALUES(prompt), help_text = VALUES(help_text),
                        response_type = VALUES(response_type), is_mandatory = VALUES(is_mandatory),
                        requires_damage_on_no = VALUES(requires_damage_on_no), allows_extra_damage = VALUES(allows_extra_damage),
                        sort_order = VALUES(sort_order), is_active = 1, updated_at = NOW(6)',
                    [
                        'template_id'          => $templateId,
                        'group_id'             => $groupId,
                        'code'                 => $item['code'],
                        'prompt'               => $item['prompt'],
                        'help_text'            => $item['help'],
                        'response_type'        => $item['response'],
                        'is_mandatory'         => (int) $item['mandatory'],
                        'requires_damage_on_no' => (int) $item['damage'],
                        'allows_extra_damage'  => 1,
                        'sort_order'           => $itemSort,
                    ]
                );
            }
        }
    }
};
