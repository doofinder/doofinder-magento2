<?php

declare(strict_types=1);

namespace Doofinder\Feed\Observer\Product;

use Doofinder\Feed\Api\ChangedItemRepositoryInterface;
use Doofinder\Feed\Api\Data\ChangedItemInterface;
use Doofinder\Feed\Helper\StoreConfig;
use Doofinder\Feed\Model\ChangedItem;
use Doofinder\Feed\Model\ChangedItem\ItemType;
use Doofinder\Feed\Model\ChangedItemFactory;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use \Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;

abstract class AbstractChangedProductObserver implements ObserverInterface
{
    /**
     * @var StoreConfig
     */
    private $storeConfig;

    /**
     * @var ChangedItemFactory
     */
    private $changedItemFactory;

    /**
     * @var ChangedItemRepositoryInterface
     */
    private $changedItemRepository;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var Configurable
     */
    private $configurableProductType;

    /**
     * @var ProductResource
     */
    private $productResource;

    /**
     * @var []
     */
    private $visibilityAllowed;

    /**
     * AbstractChangedProductObserver constructor.
     *
     * @param StoreConfig $storeConfig
     * @param ChangedItemFactory $changedItemFactory
     * @param ChangedItemRepositoryInterface $changedItemRepository
     * @param LoggerInterface $logger
     * @param Configurable $configurableProductType
     * @param ProductResource $productResource
     */
    public function __construct(
        StoreConfig $storeConfig,
        ChangedItemFactory $changedItemFactory,
        ChangedItemRepositoryInterface $changedItemRepository,
        LoggerInterface $logger,
        Configurable $configurableProductType,
        ProductResource $productResource
    ) {
        $this->storeConfig                  = $storeConfig;
        $this->changedItemFactory           = $changedItemFactory;
        $this->changedItemRepository        = $changedItemRepository;
        $this->logger                       = $logger;
        $this->configurableProductType      = $configurableProductType;
        $this->productResource              = $productResource;
        $this->visibilityAllowed            =  [Visibility::VISIBILITY_IN_SEARCH, visibility::VISIBILITY_BOTH];
    }

    /**
     * @inheritDoc
     */
    public function execute(Observer $observer)
    {
        if ($this->storeConfig->isUpdateOnSave()) {
            try {
                $product = $observer->getEvent()->getProduct();
                $parentProducts = $this->configurableProductType->getParentIdsByChild($product->getId());

                if ($this->getOperationType() == ChangedItemInterface::OPERATION_TYPE_DELETE) {
                    /* A deleted product has no websites left to tell its store views apart */
                    foreach ($this->storeConfig->getAllStores() as $store) {
                        $this->registerChangedItemStore(
                            $product,
                            (int)$store->getId(),
                            ChangedItemInterface::OPERATION_TYPE_DELETE
                        );
                    }
                } elseif ($product->getStore()->getId() == 0 ||
                    !$this->isSearchable($product->getStatus(), $product->getVisibility(), $parentProducts)
                ) {
                    /* Saved in the default scope, or disabled or hidden where it was saved, the change can
                    reach every store view of the product's websites. Each one can override the status and
                    the visibility, so each one gets the operation of its own values */
                    foreach ($this->getProductStores($product) as $store) {
                        $storeId = (int)$store->getId();
                        $this->registerChangedItemStore(
                            $product,
                            $storeId,
                            $this->getStoreOperationType($product, $storeId, $parentProducts)
                        );
                    }
                } else {
                    $this->registerChangedItemStore(
                        $product,
                        (int)$product->getStore()->getId(),
                        $this->getSaveOperationType($product)
                    );
                }
            } catch (\Exception $e) {
                $this->logger->error($e->getMessage());
            }
        }
    }

    /**
     * Registers the item by its type in the table doofinder_feed_changed_item, with the corresponding store
     *
     * @param ProductInterface $product
     * @param int $storeId
     * @param string $operationType
     */
    protected function registerChangedItemStore(ProductInterface $product, int $storeId, string $operationType)
    {
        $itemId = $product->getId();

        $itemsToInsert = [$itemId];
        $parentProducts = $this->configurableProductType->getParentIdsByChild($itemId);
        if (count($parentProducts) > 0 && $operationType != ChangedItemInterface::OPERATION_TYPE_DELETE) {
            /* When updating a product its children are also updated, so in this case
            we include the parentId but don't need to specify the itemId */
            $itemsToInsert = $parentProducts;
        }

        foreach ($itemsToInsert as $itemToInsert) {
            $changedItem = $this->createChangedItem((int)$itemToInsert, $storeId, $operationType);
            if (!$this->changedItemRepository->exists($changedItem)) {
                $this->changedItemRepository->save($changedItem);
            }
        }
    }

    /**
     * Create changed product
     *
     * @param int $itemId
     * @param int $storeId
     * @param string $operationType
     *
     * @return ChangedItem
     */
    protected function createChangedItem(int $itemId, int $storeId, string $operationType): ChangedItem
    {
        $changedItem = $this->changedItemFactory->create();
        $changedItem
            ->setItemId($itemId)
            ->setStoreId($storeId)
            ->setItemType(ItemType::PRODUCT)
            ->setOperationType($operationType);

        return $changedItem;
    }

    /**
     * Gets the active store views with a hash id of the websites the product is assigned to
     *
     * @param Product $product
     *
     * @return array
     */
    private function getProductStores(Product $product): array
    {
        $websiteIds = array_map('intval', $product->getWebsiteIds());

        return array_filter(
            $this->storeConfig->getAllStores(),
            function ($store) use ($websiteIds) {
                return in_array((int)$store->getWebsiteId(), $websiteIds, true);
            }
        );
    }

    /**
     * Gets the operation of a store view out of the status and the visibility the product has in it
     *
     * @param Product $product
     * @param int $storeId
     * @param array $parentProducts
     *
     * @return string
     */
    private function getStoreOperationType(Product $product, int $storeId, array $parentProducts): string
    {
        $productId = (int)$product->getId();
        $status = $this->productResource->getAttributeRawValue($productId, ProductInterface::STATUS, $storeId);
        $visibility = $this->productResource->getAttributeRawValue($productId, ProductInterface::VISIBILITY, $storeId);

        if (!$this->isSearchable($status, $visibility, $parentProducts)) {
            return ChangedItemInterface::OPERATION_TYPE_DELETE;
        }

        return $this->getSaveOperationType($product);
    }

    /**
     * Gets whether the saved product is a new one or one that already existed
     *
     * @param Product $product
     *
     * @return string
     */
    private function getSaveOperationType(Product $product): string
    {
        if ($product->getUpdatedAt() == $product->getCreatedAt()) {
            return ChangedItemInterface::OPERATION_TYPE_CREATE;
        }

        return ChangedItemInterface::OPERATION_TYPE_UPDATE;
    }

    /**
     * Whether a product with this status and visibility goes into the search engine
     *
     * @param mixed $status
     * @param mixed $visibility
     * @param array $parentProducts
     *
     * @return bool
     */
    private function isSearchable($status, $visibility, array $parentProducts): bool
    {
        if ($status == Status::STATUS_DISABLED) {
            return false;
        }

        /* A variant that isn't visible on its own still goes in through its parent */
        return in_array($visibility, $this->visibilityAllowed) || count($parentProducts) > 0;
    }

    /**
     * @inheritdoc
     */
    abstract protected function getOperationType(): string;
}
