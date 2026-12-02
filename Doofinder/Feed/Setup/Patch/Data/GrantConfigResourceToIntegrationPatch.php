<?php

namespace Doofinder\Feed\Setup\Patch\Data;

use Exception;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Integration\Api\IntegrationServiceInterface;
use Psr\Log\LoggerInterface;

/**
 * Class GrantConfigResourceToIntegrationPatch
 *
 * Grants the "Doofinder Integration" the permission required by the authenticated /V1/doofinder/config route.
 */
class GrantConfigResourceToIntegrationPatch implements DataPatchInterface
{
    private const DOOFINDER_INTEGRATION_NAME = 'Doofinder Integration';

    /**
     * @var IntegrationServiceInterface
     */
    private $integrationService;

    /**
     * @var ModuleDataSetupInterface
     */
    private $moduleDataSetup;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * GrantConfigResourceToIntegrationPatch constructor.
     *
     * @param ModuleDataSetupInterface $moduleDataSetup
     * @param IntegrationServiceInterface $integrationServiceInterface
     * @param LoggerInterface $logger
     */
    public function __construct(
        ModuleDataSetupInterface $moduleDataSetup,
        IntegrationServiceInterface $integrationServiceInterface,
        LoggerInterface $logger
    ) {
        $this->moduleDataSetup = $moduleDataSetup;
        $this->integrationService = $integrationServiceInterface;
        $this->logger = $logger;
    }

    /**
     * Updates the permissions of the Doofinder Integration.
     *
     * @return void
     */
    public function apply()
    {
        $this->moduleDataSetup->startSetup();
        try {
            $integration = $this->integrationService->findByName(self::DOOFINDER_INTEGRATION_NAME);
            if ($integration->getId()) {
                $this->integrationService->update([
                    'integration_id' => $integration->getId(),
                    'name' => $integration->getName(),
                    'resource' => UpgradeIntegrationPatch::RESOURCES
                ]);
            }
        } catch (Exception $e) {
            $this->logger->error(sprintf(
                'Error updating Doofinder integration: %s in %s on line %d',
                $e->getMessage(),
                $e->getFile(),
                $e->getLine()
            ));
        } finally {
            $this->moduleDataSetup->endSetup();
        }
    }

    /**
     * Returns the list of dependencies for this data patch.
     *
     * @return mixed[]
     */
    public static function getDependencies()
    {
        return [];
    }

    /**
     * Returns the list of aliases for this data patch.
     *
     * @return mixed[]
     */
    public function getAliases()
    {
        return [];
    }
}
