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

namespace Base3\MissionBay\Test\Display;

use Base3\AssistantFoundation\Api\IRetrievalCollectionDefinition;
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Session\Api\ISession;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\MissionBay\Api\IAgentComponentPresetCatalog;
use Base3\MissionBay\Api\IEmbeddingFlowDefinitionFactory;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;
use Base3\MissionBay\Api\IEmbeddingSourceDefinition;
use Base3\MissionBay\Display\EmbeddingOrchestratorConfigAdminDisplay;
use Base3\MissionBay\Service\EmbeddingFilterEvaluator;
use Base3\MissionBay\Service\EmbeddingOrchestratorStatusService;
use PHPUnit\Framework\TestCase;

final class EmbeddingOrchestratorConfigAdminDisplayTest extends TestCase {

	private function display(IRequest $request, IAuthorizationService $authorization, IEmbeddingOrchestratorConfigRepository $repository, ISession $session, IDatabase $db, ?IEmbeddingFlowDefinitionFactory $factory = null): EmbeddingOrchestratorConfigAdminDisplay {
		$translation = $this->createStub(ITranslation::class);
		$translation->method('translate')->willReturnCallback(static fn(string $set, string $section, string $key): string => $key);
		$catalog = $this->createStub(IAgentComponentPresetCatalog::class);
		$catalog->method('presetImplements')->willReturn(true);
		$collections = $this->createStub(IRetrievalCollectionDefinition::class);
		$collections->method('getCollectionKeys')->willReturn(['a', 'b']);
		$collections->method('getBackendCollectionName')->willReturnArgument(0);
		if ($factory === null) {
			$source = $this->createStub(IEmbeddingSourceDefinition::class);
			$source->method('getSourceSystem')->willReturn('example');
			$factory = $this->createStub(IEmbeddingFlowDefinitionFactory::class);
			$factory->method('resolveSourceForCollection')->willReturn($source);
		}
		return new EmbeddingOrchestratorConfigAdminDisplay(
			$request, $this->createStub(IMvcView::class), $this->createStub(ILinkTargetService::class),
			$repository, $catalog, $collections, $authorization,
			new EmbeddingFilterEvaluator($this->createStub(IClassMap::class)), $translation, $session,
			$this->createStub(IAssetResolver::class), $factory,
			new EmbeddingOrchestratorStatusService($db, $this->createStub(IStateStore::class), $repository)
		);
	}

	private function authorization(bool $native, bool $feature): IAuthorizationService {
		$authorization = $this->createStub(IAuthorizationService::class);
		$authorization->method('getDefaultAuthority')->willReturn('native-host');
		$authorization->method('decide')->willReturnCallback(static function (AuthorizationRequest $request) use ($native, $feature): AuthorizationDecision {
			$allow = ($request->permission->scope === 'system' && $request->permission->permission === 'admin' && $native)
				|| ($request->permission->scope === 'feature' && $request->permission->permission === 'embeddingorchestratorconfigadminsettingstab' && $feature);
			return $allow ? AuthorizationDecision::allow() : AuthorizationDecision::deny();
		});
		return $authorization;
	}

	public function testEveryRequestIsProtectedBeforeReadingTheBodyOrData(): void {
		foreach ([[false, true], [true, false]] as [$native, $feature]) {
			$request = $this->createMock(IRequest::class);
			$request->expects(self::never())->method('getJsonBody');
			$repository = $this->createMock(IEmbeddingOrchestratorConfigRepository::class);
			$repository->expects(self::never())->method('getConfigs');
			$repository->expects(self::never())->method('saveConfig');
			$db = $this->createMock(IDatabase::class);
			$db->expects(self::never())->method('connect');
			$display = $this->display($request, $this->authorization($native, $feature), $repository, $this->createStub(ISession::class), $db);
			self::assertSame('', $display->getOutput('html'));
			self::assertSame('', $display->getOutput('json'));
			self::assertSame(403, http_response_code());
		}
		http_response_code(200);
	}

	public function testSaveRequiresSessionCsrfBeforeAnySettingsReadsOrWrites(): void {
		$request = $this->createStub(IRequest::class);
		$request->method('getJsonBody')->willReturn(['action' => 'save', 'csrf' => 'invalid']);
		$request->method('server')->willReturn('POST');
		$repository = $this->createMock(IEmbeddingOrchestratorConfigRepository::class);
		$repository->expects(self::never())->method('getConfigs');
		$repository->expects(self::never())->method('saveConfig');
		$session = $this->createStub(ISession::class);
		$session->method('get')->willReturn(str_repeat('a', 64));
		$result = $this->display($request, $this->authorization(true, true), $repository, $session, $this->createStub(IDatabase::class))->getOutput('json');
		self::assertFalse(json_decode($result, true)['ok']);
		self::assertSame(403, http_response_code());
		http_response_code(200);
	}

	public function testCreateUsesExplicitIdAndExistingPresetContracts(): void {
		$token = str_repeat('a', 64);
		$request = $this->createStub(IRequest::class);
		$request->method('server')->willReturn('POST');
		$request->method('getJsonBody')->willReturn([
			'action' => 'save', 'csrf' => $token, 'creating' => true, 'id' => 'second', 'label' => 'Second', 'enabled' => false,
			'embedding_preset' => 'e', 'vector_store_preset' => 'v', 'collection_key' => 'b', 'filters' => []
		]);
		$repository = $this->createMock(IEmbeddingOrchestratorConfigRepository::class);
		$repository->method('getConfigs')->willReturn(['default' => ['collection_key' => 'a']]);
		$repository->expects(self::once())->method('saveConfig')->with('second', 'e', 'v', 'b', [], false, 'Second');
		$session = $this->createStub(ISession::class);
		$session->method('get')->willReturn($token);
		$source = $this->createStub(IEmbeddingSourceDefinition::class);
		$source->method('getSourceSystem')->willReturn('example');
		$factory = $this->createMock(IEmbeddingFlowDefinitionFactory::class);
		$factory->method('resolveSourceForCollection')->with('b')->willReturn($source);
		$factory->expects(self::once())->method('create')->with('second', 'example', ['embedding_preset' => 'e', 'vector_store_preset' => 'v', 'collection_key' => 'b'])->willReturn([]);
		$result = $this->display($request, $this->authorization(true, true), $repository, $session, $this->createStub(IDatabase::class), $factory)->getOutput('json');
		self::assertTrue(json_decode($result, true)['ok']);
	}
}
