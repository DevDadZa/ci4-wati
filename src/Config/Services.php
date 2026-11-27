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

use CodeIgniter\Config\BaseService;
use DevDad\Wati\Client;
use DevDad\Wati\Transport\CurlTransport;

class Services extends BaseService
{
    public static function wati(bool $getShared = true): Client
    {
        if ($getShared) {
            return static::getSharedInstance('wati');
        }
        $config = config('Wati');
        return new Client(new CurlTransport($config->timeout, $config->connectTimeout, $config->caBundle),
            $config->apiHost, $config->apiToken, $config->channel);
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
