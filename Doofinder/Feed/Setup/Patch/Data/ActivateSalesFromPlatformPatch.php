<?php

declare(strict_types=1);

namespace Doofinder\Feed\Setup\Patch\Data;

use Doofinder\Feed\ApiClient\Client;
use Doofinder\Feed\ApiClient\ManagementClientFactory;
use Doofinder\Feed\Helper\StoreConfig;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Store\Model\ResourceModel\Group\CollectionFactory as GroupCollectionFactory;
use Psr\Log\LoggerInterface;

/**
 * Asks Doofinder to take the sales of every Doofinder store from the module, which sends them since
 * 1.9.0. It runs once, when the module is updated to 1.10.0; the stores created later ask for it when
 * they are created. A failure is only logged, as the sales keep coming from the order success page.
 */
class ActivateSalesFromPlatformPatch implements DataPatchInterface
{
    /**
     * @var ManagementClientFactory
     */
    private $managementClientFactory;

    /**
     * @var StoreConfig
     */
    private $storeConfig;

    /**
     * @var GroupCollectionFactory
     */
    private $groupCollectionFactory;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * ActivateSalesFromPlatformPatch constructor.
     *
     * @param ManagementClientFactory $managementClientFactory
     * @param StoreConfig $storeConfig
     * @param GroupCollectionFactory $groupCollectionFactory
     * @param LoggerInterface $logger
     */
    public function __construct(
        ManagementClientFactory $managementClientFactory,
        StoreConfig $storeConfig,
        GroupCollectionFactory $groupCollectionFactory,
        LoggerInterface $logger
    ) {
        $this->managementClientFactory = $managementClientFactory;
        $this->storeConfig = $storeConfig;
        $this->groupCollectionFactory = $groupCollectionFactory;
        $this->logger = $logger;
    }

    /**
     * Asks it for the Doofinder store of each store group, once per store.
     *
     * @return void
     */
    public function apply()
    {
        $installationIds = [];
        foreach ($this->groupCollectionFactory->create() as $group) {
            $installationIds[] = $this->storeConfig->getInstallationId((int) $group->getId());
        }

        foreach (array_unique(array_filter($installationIds)) as $installationId) {
            try {
                $this->managementClientFactory->create(['apiType' => Client::DOOPLUGINS])
                    ->activateSales($installationId);
            } catch (\Throwable $e) {
                $this->logger->error(
                    'Error turning on the sales from the module of installation ' . $installationId . ': '
                    . $e->getMessage()
                );
            }
        }
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies()
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases()
    {
        return [];
    }
}
