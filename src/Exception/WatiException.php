<?php
/**
 * @package     DevDad CI4 WATI
 * @author      Alwyn C. Joubert (DevDad)
 * @title       WATI Integration for CodeIgniter 4
 * @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
 * @license     Proprietary License
 */
declare(strict_types=1);

namespace DevDad\Wati\Exception;

final class WatiException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus = 0,
        public readonly bool $outcomeUnknown = false)
    {
        parent::__construct($message, $httpStatus);
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
