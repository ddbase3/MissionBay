<?php declare(strict_types=1);

namespace Base3\MissionBay\Feature;

use Base3\CoreFoundation\Authorization\Api\IFeature;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\CoreFoundation\Usermanager\Permission;

/** Native feature permission for personal conversation workspace operations. */
final class ConversationWorkspaceFeature implements IFeature {

	public function __construct(private readonly ITranslation $translation) {}

	public static function getName(): string { return 'conversationworkspacefeature'; }
	public function getLabel(): string { return $this->translation->translate('Features', self::getName(), 'label'); }
	public function getDescription(): string { return $this->translation->translate('Features', self::getName(), 'description'); }
	public function getPermissions(): array { return [Permission::for('feature', self::getName())]; }
	public function getDefaultAudience(): array { return ['group' => 'authenticated']; }
}
