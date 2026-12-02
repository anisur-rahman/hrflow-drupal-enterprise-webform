<?php

declare(strict_types=1);

namespace Drupal\hrflow_api;

use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Per-user API rate limit (sliding window via the flood service).
 */
class RateLimiter {

  public const LIMIT = 120;
  public const WINDOW = 60;

  public function __construct(
    private readonly FloodInterface $flood,
    private readonly AccountProxyInterface $currentUser,
  ) {}

  /**
   * Registers one request or throws HTTP 429.
   */
  public function hit(): void {
    $identifier = 'uid:' . $this->currentUser->id();
    if (!$this->flood->isAllowed('hrflow_api', self::LIMIT, self::WINDOW, $identifier)) {
      throw new TooManyRequestsHttpException(self::WINDOW, 'API rate limit exceeded.');
    }
    $this->flood->register('hrflow_api', self::WINDOW, $identifier);
  }

}
