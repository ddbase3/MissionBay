<?php declare(strict_types=1);

namespace Base3\MissionBay\Test\Display\Fixture;

use Base3\AssistantFoundation\Api\IServiceDriverDefinition;
use Base3\Core\PluginClassMap;
use Base3\MissionBay\Api\IRetrievalCollectionSchema;
use Base3\MissionBay\Api\IVectorStoreService;
use Base3\MissionBay\Retrieval\DefaultRetrievalCollectionDefinition;
use Base3\MissionBay\ServiceDriver\QdrantVectorStoreServiceDriverDefinition;
use Base3\MissionBay\VectorStore\QdrantVectorStoreService;

final class RetrievalCollectionAdminTestClassMap extends PluginClassMap {

	public DefaultRetrievalCollectionDefinition $definition;
	public IVectorStoreService $service;

	public function getClassByInterfaceName(string $interface, string $name): ?string {
		return match ([$interface, $name]) {
			[IRetrievalCollectionSchema::class, DefaultRetrievalCollectionDefinition::getName()] => DefaultRetrievalCollectionDefinition::class,
			[IVectorStoreService::class, QdrantVectorStoreService::getName()] => QdrantVectorStoreService::class,
			default => null
		};
	}

	public function &getInstanceByInterfaceName($interface, $name, $retry = false) {
		$result = $this->getClassByInterfaceName($interface, $name) === DefaultRetrievalCollectionDefinition::class ? $this->definition : null;
		return $result;
	}

	public function &getInstancesByInterface($interface) {
		$result = match ($interface) {
			IServiceDriverDefinition::class => [new QdrantVectorStoreServiceDriverDefinition()],
			IRetrievalCollectionSchema::class => [$this->definition],
			default => []
		};
		return $result;
	}

	public function instantiate(string $class) {
		return $class === QdrantVectorStoreService::class ? $this->service : null;
	}
}
