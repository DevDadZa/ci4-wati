<?php
/**
 * @package     DevDad CI4 WATI
 * @author      Alwyn C. Joubert (DevDad)
 * @title       WATI Integration for CodeIgniter 4
 * @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
 * @license     Proprietary License
 */
declare(strict_types=1);

namespace DevDad\Wati\Config;

use CodeIgniter\Config\BaseConfig;

class Wati extends BaseConfig
{
    public string $apiHost = 'https://live-mt-server.wati.io';
    public string $apiToken = '';
    public string $channel = '';
    public int $timeout = 30;
    public int $connectTimeout = 10;
    public string $caBundle = '';
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
