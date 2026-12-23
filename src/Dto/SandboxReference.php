<?php declare(strict_types=1);

namespace Base3\MissionBay\Dto;

use InvalidArgumentException;

/** Immutable host-owned reference. An ID is not a permission or a credential. */
final readonly class SandboxReference {

	/**
	 * @param string $serviceId Configured workspace provider service ID.
	 * @param string $providerInstanceId Immutable identity returned by authenticated provider info.
	 * @param string $sandboxId Personal sandbox allocated by that provider.
	 * @throws InvalidArgumentException Invalid identifiers.
	 */
	public function __construct(
		public string $serviceId,
		public string $providerInstanceId,
		public string $sandboxId
	) {
		if (!preg_match('/^[a-z0-9._-]+$/D', $serviceId)) {
			throw new InvalidArgumentException('Invalid workspace service ID.');
		}
		self::assertUuid($providerInstanceId);
		self::assertUuid($sandboxId);
	}

	public static function assertUuid(string $value): void {
		if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $value)) {
			throw new InvalidArgumentException('Invalid workspace identifier.');
		}
	}
}
