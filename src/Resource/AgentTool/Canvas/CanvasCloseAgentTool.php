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

namespace Base3\MissionBay\Resource\AgentTool\Canvas;

use Base3\MissionBay\Resource\AbstractAgentResource;
use Base3\MissionBay\Api\IAgentTool;
use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\AssistantRuntime\Service\AgentEventDispatcher;

/**
 * CanvasCloseAgentTool
 *
 * Special tool: closes the chatbot canvas (UI-side).
 * The actual close action is performed by the frontend upon receiving the streamed ui-event.
 */
class CanvasCloseAgentTool extends AbstractAgentResource implements IAgentTool {

	public static function getName(): string {
		return 'canvascloseagenttool';
	}

	public function getDescription(): string {
		return 'Closes the chatbot canvas.';
	}

	public function getToolDefinitions(): array {
		return [[
			'type' => 'function',
			'label' => 'Canvas Close',
			'category' => 'canvas',
			'tags' => ['canvas', 'close', 'ui'],
			'priority' => 50,
			'function' => [
				'name' => 'close_canvas',
				'description' => 'Closes the chatbot canvas panel (optionally a specific canvas id).',
				'parameters' => [
					'type' => 'object',
					'properties' => [
						'canvas_id' => [
							'type' => 'string',
							'description' => 'Canvas id to close (default: "main").'
						]
					]
				]
			]
		]];
	}

	public function callTool(string $toolName, array $arguments, IAgentContext $context): array {
		if ($toolName !== 'close_canvas') {
			throw new \InvalidArgumentException("Unsupported tool: $toolName");
		}

		$canvasId = trim((string)($arguments['canvas_id'] ?? 'main'));
		if ($canvasId === '') $canvasId = 'main';

		$eventSink = AgentEventDispatcher::fromContext($context);
		if ($eventSink === null) {
			return [
				'ok' => false,
				'error' => 'Missing agent event sink in context.'
			];
		}

		try {
			AgentEventDispatcher::emit($eventSink, 'canvas.close', [
				'id' => $canvasId
			]);
		} catch (\Throwable $e) {
			return [
				'ok' => false,
				'error' => 'Failed to push canvas.close: ' . $e->getMessage()
			];
		}

		return [
			'ok' => true,
			'canvas_id' => $canvasId
		];
	}
}
