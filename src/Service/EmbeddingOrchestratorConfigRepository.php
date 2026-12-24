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

namespace Base3\MissionBay\Service;

use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;

final class EmbeddingOrchestratorConfigRepository implements IEmbeddingOrchestratorConfigRepository {

	private const GROUP = 'embedding-orchestrator';

	public function __construct(private readonly ISettingsStore $settingsStore) {}

	public function getConfigs(): array {
		$configs = [];
		foreach($this->settingsStore->getGroup(self::GROUP) as $id => $settings) {
			$id = (string)$id;
			$this->assertId($id);
			$configs[$id] = $this->normalizeConfig($settings);
		}
		ksort($configs);
		return $configs;
	}

	public function getConfig(string $id): array {
		$this->assertId($id);
		return $this->normalizeConfig($this->settingsStore->get(self::GROUP, $id, []));
	}

	private function normalizeConfig(array $settings): array {
		return [
			'embedding_preset' => $this->normalizeKey((string)($settings['embedding_preset'] ?? '')),
			'vector_store_preset' => $this->normalizeKey((string)($settings['vector_store_preset'] ?? '')),
			'collection_key' => $this->normalizeKey((string)($settings['collection_key'] ?? '')),
			'filters' => $settings['filters'] ?? null,
			'enabled' => !array_key_exists('enabled', $settings) || $settings['enabled'] === true,
			'label' => trim((string)($settings['label'] ?? ''))
		];
	}

	public function saveConfig(string $id, string $embeddingPreset, string $vectorStorePreset, string $collectionKey, array $filters, ?bool $enabled = null, ?string $label = null): void {
		$this->assertId($id);
		$embeddingPreset = $this->normalizeKey($embeddingPreset);
		$vectorStorePreset = $this->normalizeKey($vectorStorePreset);
		$collectionKey = $this->normalizeKey($collectionKey);

		if($embeddingPreset === '' || $vectorStorePreset === '' || $collectionKey === '') {
			throw new \InvalidArgumentException('Embedding preset, vector-store preset and collection key are required.');
		}

		$configs = $this->getConfigs();
		foreach ($configs as $otherId => $config) {
			if ((string)$otherId !== $id && $config['collection_key'] === $collectionKey) {
				throw new \InvalidArgumentException('Collection is already assigned to orchestrator: ' . $otherId);
			}
		}
		$before = $configs[$id] ?? null;
		if ($before !== null && $before['collection_key'] !== '' && $before['collection_key'] !== $collectionKey) {
			throw new \InvalidArgumentException('An existing orchestrator cannot change its target collection.');
		}
		$this->settingsStore->set(self::GROUP, $id, [
			'embedding_preset' => $embeddingPreset,
			'vector_store_preset' => $vectorStorePreset,
			'collection_key' => $collectionKey,
			'filters' => $filters,
			'enabled' => $enabled ?? $before['enabled'] ?? true,
			'label' => $label === null ? ($before['label'] ?? '') : trim($label)
		]);
		$this->settingsStore->save();
	}

	private function assertId(string $id): void {
		if(!preg_match('/^[a-z0-9._-]+$/D', $id) || strlen($id) > 190) {
			throw new \InvalidArgumentException('A valid orchestrator id is required.');
		}
	}

	private function normalizeKey(string $value): string {
		$value = strtolower(trim($value));
		return preg_replace('/[^a-z0-9._-]+/', '', $value) ?? '';
	}
}
