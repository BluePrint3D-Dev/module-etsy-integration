<?php
/**
 * Copyright (c) 2026 BluePrint3D Ltd. All rights reserved.
 *
 * Commercial Software License (EULA)
 * This software is licensed, not sold. Unauthorized reproduction, distribution,
 * reverse engineering, or sublicensing of this source code, modified or
 * unmodified, without an active license agreement from BluePrint3D Ltd
 * is strictly prohibited.
 *
 * @author    BluePrint3D Ltd <support@blueprint3d.dev>
 * @copyright 2026 BluePrint3D Ltd (Company No. 13473806)
 * @license   Commercial Proprietary EULA (See LICENSE.txt)
 */
namespace BluePrint3D\EtsyIntegration\Model\Product\Attribute\Source;

use BluePrint3D\EtsyIntegration\Service\EtsyClient;
use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Psr\Log\LoggerInterface;

/**
 * Class ProcessingProfile
 * Product dropdown of the shop's Etsy processing profiles (readiness state definitions).
 */
class ProcessingProfile extends AbstractSource
{
    /**
     * Cache key for the fetched profile list.
     */
    private const CACHE_KEY = 'blueprint3d_etsy_processing_profiles';

    /**
     * How long a fetched list is reused, in seconds.
     */
    private const CACHE_LIFETIME = 3600;

    /**
     * @var EtsyClient
     */
    private $etsyClient;

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @var CacheInterface
     */
    private $cache;

    /**
     * @var Json
     */
    private $json;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * ProcessingProfile constructor.
     *
     * @param EtsyClient $etsyClient
     * @param ScopeConfigInterface $scopeConfig
     * @param CacheInterface $cache
     * @param Json $json
     * @param LoggerInterface $logger
     */
    public function __construct(
        EtsyClient $etsyClient,
        ScopeConfigInterface $scopeConfig,
        CacheInterface $cache,
        Json $json,
        LoggerInterface $logger
    ) {
        $this->etsyClient = $etsyClient;
        $this->scopeConfig = $scopeConfig;
        $this->cache = $cache;
        $this->json = $json;
        $this->logger = $logger;
    }

    /**
     * The "default" choice followed by every processing profile in the shop.
     *
     * An unreachable or unconnected Etsy account leaves only the default, so the product form still loads.
     *
     * @return array
     */
    public function getAllOptions()
    {
        $options = [['value' => '', 'label' => __('Use the default (first profile in the shop)')]];

        return array_merge($options, $this->getProfiles());
    }

    /**
     * Profiles as dropdown options, cached to avoid calling Etsy on every product page.
     *
     * @return array
     */
    private function getProfiles(): array
    {
        $shopId = $this->scopeConfig->getValue('etsy_integration/api/shop_id');
        if (!$shopId) {
            return [];
        }

        try {
            $cached = $this->cache->load(self::CACHE_KEY);
            if ($cached) {
                return $this->json->unserialize($cached);
            }

            $response = $this->etsyClient->request("shops/{$shopId}/readiness-state-definitions", 'GET');
            $profiles = [];
            foreach ($response['results'] ?? [] as $profile) {
                $profiles[] = [
                    'value' => (string)$profile['readiness_state_id'],
                    'label' => $this->describe($profile),
                ];
            }
            if ($profiles) {
                $this->cache->save($this->json->serialize($profiles), self::CACHE_KEY, [], self::CACHE_LIFETIME);
            }

            return $profiles;
        } catch (\Exception $e) {
            $this->logger->warning('ETSY: could not list processing profiles: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * A readable name for a profile, from whichever timing fields Etsy returned.
     *
     * @param array $profile
     * @return string
     */
    private function describe(array $profile): string
    {
        $state = ucfirst(str_replace('_', ' ', (string)($profile['readiness_state'] ?? 'Profile')));

        $timing = (string)($profile['processing_days_display_label'] ?? '');
        if ($timing === '') {
            $min = $profile['min_processing_days'] ?? $profile['min_processing_time'] ?? null;
            $max = $profile['max_processing_days'] ?? $profile['max_processing_time'] ?? null;
            if ($min !== null && $max !== null) {
                $unit = (string)($profile['processing_time_unit'] ?? 'days');
                $timing = "{$min}-{$max} {$unit}";
            }
        }

        return $state . ($timing !== '' ? ", {$timing}" : '') . " (ID {$profile['readiness_state_id']})";
    }
}
