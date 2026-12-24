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

class HelloWorldCanvasAgentTool extends AbstractAgentResource implements IAgentTool {

	public static function getName(): string {
		return 'helloworldcanvasagenttool';
	}

	public function getDescription(): string {
		return 'Demo tool that opens a canvas and renders two HTML blocks.';
	}

	public function getToolDefinitions(): array {
		return [[
			'type' => 'function',
			'label' => 'Hello World Canvas',
			'category' => 'demo',
			'tags' => ['demo', 'canvas', 'ui'],
			'priority' => 50,
			'function' => [
				'name' => 'hello_world_canvas',
				'description' => 'Opens the chatbot canvas and renders a hello-world demo (two HTML blocks).',
				'parameters' => [
					'type' => 'object',
					'properties' => [
						'canvas_id' => [
							'type' => 'string',
							'description' => 'Target canvas id (default: "main").'
						],
						'title' => [
							'type' => 'string',
							'description' => 'Canvas title (default: "Hello Canvas").'
						],
						'open' => [
							'type' => 'boolean',
							'description' => 'Whether to open/focus the canvas (default: true).'
						]
					]
				]
			]
		]];
	}

	public function callTool(string $toolName, array $arguments, IAgentContext $context): array {
		if ($toolName !== 'hello_world_canvas') {
			throw new \InvalidArgumentException("Unsupported tool: $toolName");
		}

		$canvasId = trim((string)($arguments['canvas_id'] ?? 'main'));
		if ($canvasId === '') $canvasId = 'main';

		$title = trim((string)($arguments['title'] ?? 'Hello Canvas'));
		if ($title === '') $title = 'Hello Canvas';

		$open = $arguments['open'] ?? true;
		$open = filter_var($open, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
		if ($open === null) $open = true;

		$eventSink = AgentEventDispatcher::fromContext($context);
		if ($eventSink === null) {
			return [
				'ok' => false,
				'error' => 'Missing agent event sink in context.'
			];
		}

		$blocks = [
			[
				'type' => 'html',
				'html' => '<div class="canvas-card"><h2>Hello World 👋</h2><p>Das ist Block #1 aus einem Tool.</p></div>',
				'sanitize' => true
			],
			[
				'type' => 'html',
				'html' => '<div class="canvas-card"><h3>Block #2</h3><ul><li>HTML Block</li><li>aus MissionBay Tool</li></ul></div>',
				'sanitize' => true
			]
		];

		try {
			if ($open) {
				AgentEventDispatcher::emit($eventSink, 'canvas.open', [
					'id' => $canvasId,
					'title' => $title,
					'focus' => true
				]);
			}

			AgentEventDispatcher::emit($eventSink, 'canvas.render', [
				'id' => $canvasId,
				'mode' => 'replace',
				'title' => $title,
				'blocks' => $blocks
			]);
		} catch (\Throwable $e) {
			return [
				'ok' => false,
				'error' => 'Failed to push canvas events: ' . $e->getMessage()
			];
		}

		return [
			'ok' => true,
			'canvas_id' => $canvasId
		];
	}
}

