<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of MissionBay for BASE3 Framework.
 *
 * MissionBay extends the BASE3 framework with a modular runtime
 * foundation for agent flows, reusable nodes, and dockable resources.
 * It provides declarative execution for AI-driven workflows.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0-or-later
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de/v/missionbay
 * https://github.com/ddbase3/MissionBay
 **********************************************************************/


namespace Base3\MissionBay\Test\Migration;

use Base3\CoreFoundation\Migration\Exception\MigrationException;
use Base3\MissionBay\Migration\Migration002MemoryEncryptionProfileReference;
use Base3\MissionBay\Service\AgentComponentPresetRepository;
use Base3\MissionBay\Test\Service\ConversationSettingsStoreDouble;
use PHPUnit\Framework\TestCase;

final class Migration002MemoryEncryptionProfileReferenceTest extends TestCase {

	private function createMemoryEncryptionFixtureGroups(): array {
		return [
			'keyharbor_encryption_profiles' => ['profile-a' => ['method' => 'xchacha20poly1305-v1']],
			'keyharbor_encryption_targets' => ['missionbay:preset_a_b' => ['profile_id' => 'profile-a']],
			'agent-component-preset' => [
				'a-b' => ['id' => 'a-b', 'type' => 'databasememoryagentresource', 'enabled' => false, 'config' => ['max' => 20, 'custom' => ['preserve' => true]]],
				'unassigned' => ['id' => 'unassigned', 'type' => 'databasememoryagentresource', 'config' => []],
				'other' => ['id' => 'other', 'type' => 'retrievalagenttool', 'config' => ['collectionkey' => 'docs']]
			]
		];
	}

	public function testTransferIsIdempotentAndReversibleWithoutAlteringOtherRecords(): void {
		$groups = $this->createMemoryEncryptionFixtureGroups();
		$store = new ConversationSettingsStoreDouble($groups);
		$repository = new AgentComponentPresetRepository($store, new \Base3\MissionBay\Test\Display\Fixture\ConnectionConfigTestClassMap([]), new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability());
		$migration = new Migration002MemoryEncryptionProfileReference($store, $repository);
		$migration->up();
		$migration->up();
		$expected = $groups['agent-component-preset'];
		$expected['a-b']['config']['encryptionprofile'] = 'profile-a';
		self::assertSame($expected, $store->getGroup('agent-component-preset'));
		self::assertSame([], $store->getGroup('keyharbor_encryption_targets'));
		self::assertSame($groups['keyharbor_encryption_profiles'], $store->getGroup('keyharbor_encryption_profiles'));
		$migration->down();
		$migration->down();
		foreach ($groups as $group => $records) self::assertSame($records, $store->getGroup($group));
	}

	public function testConflictsAndOrphansAreRejectedBeforeAnySettingsChange(): void {
		$cases = [];
		$groups = $this->createMemoryEncryptionFixtureGroups();
		$groups['agent-component-preset']['a-b']['config']['encryptionprofile'] = '';
		$cases[] = $groups;
		$groups = $this->createMemoryEncryptionFixtureGroups();
		$groups['keyharbor_encryption_targets']['missionbay:preset_orphan'] = ['profile_id' => 'profile-a'];
		$cases[] = $groups;
		$groups = $this->createMemoryEncryptionFixtureGroups();
		$groups['agent-component-preset']['a_b'] = ['type' => 'databasememoryagentresource', 'config' => []];
		$cases[] = $groups;
		$groups = $this->createMemoryEncryptionFixtureGroups();
		$groups['keyharbor_encryption_profiles'] = [];
		$cases[] = $groups;
		$groups = $this->createMemoryEncryptionFixtureGroups();
		$groups['keyharbor_encryption_targets']['missionbay:preset_a_b']['unknown'] = true;
		$cases[] = $groups;
		foreach ($cases as $groups) {
			$store = new ConversationSettingsStoreDouble($groups);
			try {
				(new Migration002MemoryEncryptionProfileReference($store, new AgentComponentPresetRepository($store, new \Base3\MissionBay\Test\Display\Fixture\ConnectionConfigTestClassMap([]), new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())))->up();
				self::fail('Invalid legacy mapping must stop the migration.');
			} catch (MigrationException) {
				foreach ($groups as $group => $records) self::assertSame($records, $store->getGroup($group));
			}
		}
	}

	public function testAlreadyPersistedIdenticalReferenceCanResumeAfterInterruption(): void {
		$groups = $this->createMemoryEncryptionFixtureGroups();
		$groups['agent-component-preset']['a-b']['config']['encryptionprofile'] = 'profile-a';
		$store = new ConversationSettingsStoreDouble($groups);
		(new Migration002MemoryEncryptionProfileReference($store, new AgentComponentPresetRepository($store, new \Base3\MissionBay\Test\Display\Fixture\ConnectionConfigTestClassMap([]), new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())))->up();
		self::assertSame($groups['agent-component-preset'], $store->getGroup('agent-component-preset'));
		self::assertSame([], $store->getGroup('keyharbor_encryption_targets'));
	}
}
