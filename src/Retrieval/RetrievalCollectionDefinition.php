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

namespace Base3\MissionBay\Retrieval;

use Base3\AssistantFoundation\Dto\RetrievalIndexItem;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\MissionBay\Api\IRetrievalCollectionConfigRepository;
use Base3\MissionBay\Api\IRetrievalCollectionSchema;
use Base3\MissionBay\Api\IRetrievalCollectionReadAccess;

/**
 * Resolves the explicitly selected schema of each collection.
 */
final class RetrievalCollectionDefinition implements IRetrievalCollectionReadAccess {

	public function __construct(
		private readonly IRetrievalCollectionConfigRepository $repository,
		private readonly IClassMap $classMap
	) {}

	public function getCollectionKeys(): array {
		return array_keys(array_filter($this->repository->getCollections(), static fn(array $record): bool => !in_array('', $record, true)));
	}

	public function getBackendCollectionName(string $collectionKey): string {
		return $this->repository->getBackendCollectionName($collectionKey);
	}

	public function getIndexSchema(string $collectionKey): array {
		$schema = $this->schema($collectionKey)->getIndexSchema($collectionKey);
		if(isset($schema['dense'])) {
			$schema['dense']['size'] = $this->repository->getDimensions($collectionKey);
		}
		return $schema;
	}

	public function getPayloadSchema(string $collectionKey): array {
		return $this->schema($collectionKey)->getPayloadSchema($collectionKey);
	}

	public function getAgentFilterSchema(string $collectionKey): array {
		return $this->schema($collectionKey)->getAgentFilterSchema($collectionKey);
	}

	public function getAgentContextFields(string $collectionKey): array {
		return $this->schema($collectionKey)->getAgentContextFields($collectionKey);
	}

	public function getContextSchema(string $collectionKey): array {
		return $this->schema($collectionKey)->getContextSchema($collectionKey);
	}

	public function getPhoneticEncoderNames(string $collectionKey, array $context = []): array {
		return $this->schema($collectionKey)->getPhoneticEncoderNames($collectionKey, $context);
	}

	public function validate(RetrievalIndexItem $item): void {
		$this->schema($item->collectionKey)->validate($item);
	}

	public function buildPayload(RetrievalIndexItem $item): array {
		return $this->schema($item->collectionKey)->buildPayload($item);
	}

	public function projectPayload(string $collectionKey, array $payload): array {
		return $this->schema($collectionKey)->projectPayload($collectionKey, $payload);
	}

	public function getReadFilter(string $collectionKey): ?array {
		$schema = $this->schema($collectionKey);
		return $schema instanceof IRetrievalCollectionReadAccess ? $schema->getReadFilter($collectionKey) : null;
	}

	public function getReadablePayloadKeys(string $collectionKey, array $payloads): array {
		$schema = $this->schema($collectionKey);
		return $schema instanceof IRetrievalCollectionReadAccess
			? $schema->getReadablePayloadKeys($collectionKey, $payloads)
			: array_keys($payloads);
	}

	private function schema(string $collectionKey): IRetrievalCollectionSchema {
		$name = $this->repository->getCollection($collectionKey)['definition'];
		$schema = $this->classMap->getInstanceByInterfaceName(IRetrievalCollectionSchema::class, $name);
		if(!$schema instanceof IRetrievalCollectionSchema) {
			throw new \RuntimeException('Collection definition not installed: ' . $name);
		}
		return $schema;
	}
}
