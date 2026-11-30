<?php

declare(strict_types=1);

namespace Doofinder\Feed\Model;

use Magento\Catalog\Api\Data\ProductExtension;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\CategoryListInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Helper\ImageFactory;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type as ProductType;
use Magento\Catalog\Model\ProductFactory;
use Magento\Catalog\Model\ProductRepository as ProductRepositoryBase;
use Magento\Catalog\Model\ResourceModel\Product as ProductResourceModel;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\GroupedProduct\Model\Product\Type\Grouped as GroupedType;
use Magento\Store\Api\StoreConfigManagerInterface as MagentoStoreConfig;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Directory\Model\CurrencyFactory;
use Doofinder\Feed\Helper\ProductFactory as ProductHelperFactory;
use Doofinder\Feed\Helper\PriceFactory as PriceHelperFactory;
use Doofinder\Feed\Helper\InventoryFactory as InventoryHelperFactory;
use Doofinder\Feed\Helper\StoreConfig;

class ProductRepository implements \Magento\Catalog\Api\ProductRepositoryInterface
{
    /** @var \Doofinder\Feed\Helper\ImageFactory */
    protected $imageHelperFactory;

    /** @var \Magento\Store\Model\App\Emulation */
    protected $appEmulation;

    /** @var \Magento\Catalog\Api\CategoryListInterface */
    protected $categoryListInterface;

    /** @var \Doofinder\Feed\Helper\ProductFactory */
    protected $productHelperFactory;

    /** @var \Doofinder\Feed\Helper\PriceFactory */
    protected $priceHelperFactory;

    /** @var \Magento\Directory\Model\CurrencyFactory */
    protected $currencyFactory;

    /** @var \Doofinder\Feed\Helper\InventoryFactory */
    protected $inventoryHelperFactory;

    /** @var \Doofinder\Feed\Model\Store\Config */
    protected $storeConfig;

    /** @var \Magento\Store\Model\StoreManagerInterface */
    protected $magentoStoreConfig;

    /** @var \Magento\Framework\App\Config\ScopeConfigInterface */
    protected $scopeConfig;

    /** @var \Magento\Catalog\Model\ProductFactory */
    protected $productFactory;

    /** @var \Magento\Catalog\Model\ResourceModel\Product\CollectionFactory */
    protected $productCollectionFactory;

    /** @var \Magento\Framework\Api\SearchCriteriaBuilder */
    protected $searchCriteriaBuilder;

    /** @var \Magento\Catalog\Model\ResourceModel\Product */
    protected $resourceModel;

    /** @var \Magento\Store\Model\StoreManagerInterface */
    protected $storeManager;

    /** @var \Magento\Catalog\Model\ProductRepository */
    protected $productRepositoryBase;

    /** @var int */
    protected $cacheLimit;

    /** @var array */
    protected $instances = [];

    /** @var array */
    protected $instancesById = [];

    /** @var string[] */
    protected $excludedCustomAttributes = [];

    /** @var string[]|null */
    private $indexableAttributeCodes = null;

    /** @var \Magento\Framework\Serialize\Serializer\Json|null */
    private $serializer;

    /**
     * ProductRepository constructor.
     *
     * @param ImageFactory $imageHelperFactory Factory for creating image helper instances.
     * @param Emulation $appEmulation Application emulation for store context.
     * @param CategoryListInterface $categoryListInterface Category list interface.
     * @param ProductHelperFactory $productHelperFactory Factory for product helper instances.
     * @param PriceHelperFactory $priceHelperFactory Factory for price helper instances.
     * @param CurrencyFactory $currencyFactory Currency factory instance.
     * @param InventoryHelperFactory $inventoryHelperFactory Factory for inventory helper instances.
     * @param StoreConfig $storeConfig Custom module store config.
     * @param MagentoStoreConfig $magentoStoreConfig Magento core store config.
     * @param ScopeConfigInterface $scopeConfig Magento core scope config.
     * @param ProductFactory $productFactory Product factory instance.
     * @param ProductCollectionFactory $productCollectionFactory Product collection factory instance.
     * @param SearchCriteriaBuilder $searchCriteriaBuilder Search criteria builder.
     * @param ProductResourceModel $resourceModel Product resource model.
     * @param StoreManagerInterface $storeManager Store manager interface.
     * @param ProductRepositoryBase $productRepositoryBase Base product repository.
     * @param int $cacheLimit Product cache size limit (default: 1000).
     * @param Json|null $serializer JSON serializer (optional).
     */
    public function __construct(
        ImageFactory $imageHelperFactory,
        Emulation $appEmulation,
        CategoryListInterface $categoryListInterface,
        ProductHelperFactory $productHelperFactory,
        PriceHelperFactory $priceHelperFactory,
        CurrencyFactory $currencyFactory,
        InventoryHelperFactory $inventoryHelperFactory,
        StoreConfig $storeConfig,
        MagentoStoreConfig $magentoStoreConfig,
        ScopeConfigInterface $scopeConfig,
        ProductFactory $productFactory,
        ProductCollectionFactory $productCollectionFactory,
        SearchCriteriaBuilder $searchCriteriaBuilder,
        ProductResourceModel $resourceModel,
        StoreManagerInterface $storeManager,
        ProductRepositoryBase $productRepositoryBase,
        $cacheLimit = 1000,
        ?Json $serializer = null
    ) {
        $this->imageHelperFactory = $imageHelperFactory;
        $this->appEmulation = $appEmulation;
        $this->categoryListInterface = $categoryListInterface;
        $this->productHelperFactory = $productHelperFactory;
        $this->priceHelperFactory = $priceHelperFactory;
        $this->inventoryHelperFactory = $inventoryHelperFactory;
        $this->storeConfig = $storeConfig;
        $this->magentoStoreConfig = $magentoStoreConfig;
        $this->scopeConfig = $scopeConfig;
        $this->productFactory = $productFactory;
        $this->productCollectionFactory = $productCollectionFactory;
        $this->searchCriteriaBuilder = $searchCriteriaBuilder;
        $this->resourceModel = $resourceModel;
        $this->storeManager = $storeManager;
        $this->productRepositoryBase = $productRepositoryBase;
        $this->currencyFactory = $currencyFactory;
        $this->cacheLimit = $cacheLimit;
        $this->instances = [];
        $this->instancesById = [];
        //Add here any custom attributes we want to exclude from indexation
        $this->excludedCustomAttributes = ['special_price', 'special_from_date', 'special_to_date'];
        $this->serializer = $serializer ?: ObjectManager::getInstance()->get(Json::class);
    }

    /**
     * @inheritDoc
     */
    public function get($sku, $editMode = false, $storeId = null, $forceReload = false): ProductInterface
    {
        $cacheKey = $this->getCacheKey([$editMode, $storeId]);
        $cachedProduct = $this->getProductFromLocalCache($sku, $cacheKey);
        if ($cachedProduct === null || $forceReload) {
            $product = $this->productFactory->create();
            $productId = $this->resourceModel->getIdBySku($sku);
            if (!$productId) {
                throw new NoSuchEntityException(
                    __("The product that was requested doesn't exist. Verify the product and try again.")
                );
            }
            if ($editMode) {
                $product->setData('_edit_mode', true);
            }
            if ($storeId !== null) {
                $product->setData('store_id', $storeId);
            } else {
                // Start Custom code here
                $storeId = $this->storeManager->getStore()->getId();
            }
            $product->load($productId);
            $this->appEmulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);
            $this->setExtensionAttributes($product, $storeId);
            $this->setCustomAttributes($product);
            $this->appEmulation->stopEnvironmentEmulation();
            // End Custom code here
            $this->cacheProduct($cacheKey, $product);
            $cachedProduct = $product;
        }

        return $cachedProduct;
    }

    /**
     * @inheritDoc
     */
    public function getList(SearchCriteriaInterface $searchCriteria)
    {
        $searchResult = $this->productRepositoryBase->getList($searchCriteria);
        $this->backfillMissingAttributes($searchResult->getItems());
        $storeId = null;

        foreach ($searchResult->getItems() as $product) {
            if ($storeId !== $product->getStoreId()) {
                $storeId = $product->getStoreId();
                $this->appEmulation->stopEnvironmentEmulation();
                $this->appEmulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);
            }

            $this->setExtensionAttributes($product, $storeId);
            $this->setCustomAttributes($product);
        }
        $this->appEmulation->stopEnvironmentEmulation();

        return $searchResult;
    }

    /**
     * @inheritdoc
     */
    public function save(ProductInterface $product, $saveOptions = false)
    {
        return $this->productRepositoryBase->save($product, $saveOptions);
    }

    /**
     * @inheritdoc
     */
    public function delete(ProductInterface $product)
    {
        return $this->productRepositoryBase->delete($product);
    }

    /**
     * @inheritdoc
     */
    public function getById($productId, $editMode = false, $storeId = null, $forceReload = false)
    {
        return $this->productRepositoryBase->getById($productId, $editMode, $storeId, $forceReload);
    }

    /**
     * @inheritdoc
     */
    public function deleteById($sku)
    {
        return $this->productRepositoryBase->deleteById($sku);
    }

    /**
     * Get key for cache
     *
     * @param array $data
     * @return string
     */
    public function getCacheKey($data)
    {
        $serializeData = [];
        foreach ($data as $key => $value) {
            if (is_object($value)) {
                $serializeData[$key] = $value->getId();
            } else {
                $serializeData[$key] = $value;
            }
        }

        $serializeData = $this->serializer->serialize($serializeData);
        return sha1($serializeData);
    }

    /**
     * Resets the cached product instances and their indexed IDs.
     *
     * This method clears both $instances and $instancesById arrays,
     * ensuring a fresh state for product processing.
     *
     * @return void
     */
    public function _resetState()
    {
        $this->instances = [];
        $this->instancesById = [];
    }

    /**
     * Retrieve product image
     *
     * @param Product $product
     * @param string $imageId
     * @param array|null $attributes
     * @return ImageHelper
     */
    private function getImage(Product $product, string $imageId, ?array $attributes = []): ImageHelper
    {
        return $this->imageHelperFactory->create()->init($product, $imageId, $attributes);
    }

    /**
     * Retrieve the product URL
     *
     * @param Product $product
     * @return String
     */
    private function getProductUrl(Product $product): string
    {
        return $this->productHelperFactory->create()->getProductUrl($product);
    }

    /**
     * Add product to internal cache and truncate cache if it has more than cacheLimit elements.
     *
     * @param string $cacheKey
     * @param ProductInterface $product
     * @return void
     */
    private function cacheProduct(string $cacheKey, ProductInterface $product): void
    {
        $this->instancesById[$product->getId()][$cacheKey] = $product;
        $this->saveProductInLocalCache($product, $cacheKey);

        if ($this->cacheLimit && count($this->instances) > $this->cacheLimit) {
            $offset = round($this->cacheLimit / -2);
            $this->instancesById = array_slice($this->instancesById, (int) $offset, null, true);
            $this->instances = array_slice($this->instances, (int) $offset, null, true);
        }
    }

    /**
     * Gets product from the local cache by SKU.
     *
     * @param string $sku
     * @param string $cacheKey
     * @return Product|null
     */
    private function getProductFromLocalCache(string $sku, string $cacheKey): ?Product
    {
        $preparedSku = $this->prepareSku($sku);

        return $this->instances[$preparedSku][$cacheKey] ?? null;
    }

    /**
     * Saves product in the local cache by sku.
     *
     * @param ProductInterface $product
     * @param string $cacheKey
     * @return void
     */
    private function saveProductInLocalCache(ProductInterface $product, string $cacheKey): void
    {
        $preparedSku = $this->prepareSku($product->getSku());
        $this->instances[$preparedSku][$cacheKey] = $product;
    }

    /**
     * Converts SKU to lower case and trims.
     *
     * @param string $sku
     * @return string
     */
    private function prepareSku(string $sku): string
    {
        return mb_strtolower(trim($sku));
    }

    /**
     * Function to send every indexable attribute of a product as a custom attribute.
     *
     * Here we will update also the value of the custom attribute (id of the option selected) by the option text.
     *
     * @param ProductInterface $product
     * @return void
     */
    private function setCustomAttributes($product): void
    {
        $productHelper = $this->productHelperFactory->create();

        foreach ($this->getIndexableAttributeCodes() as $code) {
            if (isset($product[$code])) {
                $product->setCustomAttribute($code, $productHelper->getAttribute($product, $code));
            }
        }

        // Fields that we want to send always as custom attributes
        $thumbnailImageUrl = $this->getImage($product, 'product_thumbnail_image')->getUrl();
        $product->setCustomAttribute('thumbnail', $thumbnailImageUrl);
        $smallImageUrl = $this->getImage($product, 'product_small_image')->getUrl();
        $product->setCustomAttribute('small_image', $smallImageUrl);
        $this->removeExcludedCustomAttributes($product);
    }

    /**
     * Fill in the indexable attributes that the product collection did not hydrate
     *
     * Products coming from getList() are hydrated by a collection whose attribute load resolves
     * values through the entity id, while get() reads them through the link field of the loaded
     * row. On some installations both do not agree and a value present in the database is missing
     * from the collection item, so it never reaches the feed. Read those values once per page,
     * keyed by the same link field get() uses, and fill in only the keys that are missing.
     *
     * @param ProductInterface[] $products
     * @return void
     */
    private function backfillMissingAttributes(array $products): void
    {
        $linkField = $this->resourceModel->getLinkField();
        $productsMissingAttributesByLink = [];
        $missingAttributeCodes = [];

        foreach ($products as $product) {
            $linkId = $this->getLinkId($product, $linkField);
            if (!$linkId) {
                continue;
            }

            foreach ($this->getIndexableAttributeCodes() as $code) {
                if (isset($product[$code])) {
                    continue;
                }
                $productsMissingAttributesByLink[$linkId] = $product;
                $missingAttributeCodes[] = $code;
            }
        }

        if (!$productsMissingAttributesByLink) {
            return;
        }

        $storeId = (int) reset($productsMissingAttributesByLink)->getStoreId();
        $values = $this->fetchRawAttributeValues(
            array_keys($productsMissingAttributesByLink),
            $missingAttributeCodes,
            $storeId,
            $linkField
        );

        foreach ($productsMissingAttributesByLink as $linkId => $product) {
            foreach ($values[$linkId] ?? [] as $code => $value) {
                if (isset($product[$code]) || $value === null || $value === '') {
                    continue;
                }
                $product->setData($code, $value);
            }
        }
    }

    /**
     * Resolve the row the attribute values of a product hang from
     *
     * The collection selects the whole entity table, so items carry the link field. When they do
     * not, the entity id is only a valid substitute where both are the same column: on an
     * installation where they differ, a row id taken from an entity id points at another product's
     * row, so the product is left alone instead.
     *
     * @param ProductInterface $product
     * @param string $linkField
     * @return int
     */
    private function getLinkId($product, string $linkField): int
    {
        $linkId = (int) $product->getData($linkField);

        if (!$linkId && $linkField === $this->resourceModel->getEntityIdField()) {
            $linkId = (int) $product->getId();
        }

        return $linkId;
    }

    /**
     * Read attribute values straight from the EAV tables, one query per backend table
     *
     * Values are ordered by store id so that a store scoped value overwrites the default one,
     * which is how the product model resolves them when it is loaded by get().
     *
     * @param int[] $linkIds
     * @param string[] $codes
     * @param int $storeId
     * @param string $linkField
     * @return array<int, array<string, mixed>>
     */
    private function fetchRawAttributeValues(array $linkIds, array $codes, int $storeId, string $linkField): array
    {
        $attributesByTable = [];

        foreach ($codes as $code) {
            $attribute = $this->resourceModel->getAttribute($code);
            if (!$attribute || !$attribute->getId() || $attribute->getBackend()->isStatic()) {
                continue;
            }
            $attributesByTable[$attribute->getBackend()->getTable()][(int) $attribute->getId()] = $code;
        }

        $connection = $this->resourceModel->getConnection();
        $values = [];

        foreach ($attributesByTable as $table => $attributes) {
            $select = $connection->select()
                ->from(['v' => $table], [$linkField, 'attribute_id', 'value'])
                ->where("v.$linkField IN (?)", $linkIds)
                ->where('v.attribute_id IN (?)', array_keys($attributes))
                ->where('v.store_id IN (?)', [Store::DEFAULT_STORE_ID, $storeId])
                ->order('v.store_id ASC');

            foreach ($connection->fetchAll($select) as $row) {
                $values[(int) $row[$linkField]][$attributes[(int) $row['attribute_id']]] = $row['value'];
            }
        }

        return $values;
    }

    /**
     * Function to get the indexable attribute codes, memoized because getList() resolves them per product.
     *
     * @return string[]
     */
    private function getIndexableAttributeCodes(): array
    {
        if ($this->indexableAttributeCodes === null) {
            $this->indexableAttributeCodes = $this->storeConfig->getIndexableAttributeCodes();
        }

        return $this->indexableAttributeCodes;
    }

    /**
     * Function to add the extension attributes to the product
     *
     * @param ProductInterface $product
     * @param int $storeId
     * @return void
     */
    private function setExtensionAttributes($product, $storeId): void
    {
        $priceHelper = $this->priceHelperFactory->create();
        $productHelper = $this->productHelperFactory->create();
        $inventoryHelper = $this->inventoryHelperFactory->create();
        $storeCode = $this->storeManager->getStore($storeId)->getCode();

        $extensionAttributes = $product->getExtensionAttributes();

        $stockId = $inventoryHelper->getStockIdByStore((int) $storeId);
        $stockAndStatus = $inventoryHelper->getQuantityAndAvailability($product, $stockId);
        if ($product->getTypeId() === ProductType::TYPE_BUNDLE) {
            $product->setData('is_salable', $stockAndStatus[1]);
            $product->unsetData('salable');
        }

        $extensionAttributes->setUrlFull($this->getProductUrl($product));
        $extensionAttributes->setIsInStock($stockAndStatus[1]);
        $extensionAttributes->setStockQuantity((float) $stockAndStatus[0]);
        $extensionAttributes->setBaseUrl($this->magentoStoreConfig->getStoreConfigs([$storeCode])[0]->getBaseUrl());
        $enabledCfgLinks = $this->getEnabledConfigurableLinks($extensionAttributes->getConfigurableProductLinks());
        $extensionAttributes->setConfigurableProductLinks($enabledCfgLinks);
        $extensionAttributes->setBaseMediaUrl(
            $this->magentoStoreConfig->getStoreConfigs([$storeCode])[0]->getBaseMediaUrl()
        );

        $categories = $extensionAttributes->getCategoryLinks();
        if (is_array($categories)) {
            $extensionAttributes->setCategoryLinks($this->getCategoriesInformation($categories));
        }

        $store = $this->storeManager->getStore($storeId);
        $rates = $this->getRatesFromBaseCurrency($store);
        $currentCurrencyRate = $rates[$store->getCurrentCurrencyCode()] ?? 1.0;
        $defaultCurrencyRate = $rates[$store->getDefaultCurrencyCode()] ?? $currentCurrencyRate;

        $basePrice = $priceHelper->getProductPrice($product, 'regular_price') / $currentCurrencyRate;
        $baseSpecialPrice = $priceHelper->getProductPrice($product, 'final_price') / $currentCurrencyRate;
        $extensionAttributes->setPrice(round($basePrice * $defaultCurrencyRate, 2));
        if ($basePrice != $baseSpecialPrice && $baseSpecialPrice != 0) {
            $extensionAttributes->setSpecialPrice(round($baseSpecialPrice * $defaultCurrencyRate, 2));
        }

        $cost = $product->getData('cost');
        $cost = is_numeric($cost) ? round((float) $cost, 2) : null;
        $extensionAttributes->setPurchasePrice($cost);

        $dfMultiprice = $this->getProductMultiprice($product, $store, $rates, $basePrice, $baseSpecialPrice);
        $dfMultipriceJson = $this->serializer->serialize($dfMultiprice);
        $extensionAttributes->setDfMultiprice($dfMultipriceJson);

        $dfImageSize = $this->storeConfig->getValueFromConfig(
            "doofinder_config_config/doofinder_image/doofinder_image_size"
        );
        $extensionAttributes->setImage($productHelper
            ->getProductImageUrl(
                $product,
                $dfImageSize
            ));

        $imagesLinks = $this->getProductImagesLinks($product, $dfImageSize);
        $extensionAttributes->setImagesLinks($imagesLinks);

        $configurableProductsOptions = $extensionAttributes->getConfigurableProductOptions();
        $extensionAttributes->setConfigurableProductOptions(
            $this->updateConfigurableProductOptions($configurableProductsOptions)
        );

        $extensionAttributes->setMaximumQuantity($inventoryHelper->getMaximumOrderQuantity($product, $stockId));
        $extensionAttributes->setMinimumQuantity($inventoryHelper->getMinimumOrderQuantity($product, $stockId));

        $product->setExtensionAttributes($extensionAttributes);
    }

    /**
     * Gets the exchange rates from the store base currency to its allowed, current and default currencies.
     *
     * Currencies without a configured rate are left out, so prices are never indexed in a currency
     * Magento itself cannot convert to.
     *
     * @param Store $store Store to get the rates for.
     * @return array<string, float> Map of currency code => rate from the base currency.
     */
    private function getRatesFromBaseCurrency($store): array
    {
        $baseCurrency = $this->currencyFactory->create()->load($store->getBaseCurrencyCode());
        $currencyCodes = array_unique(array_merge(
            $store->getAvailableCurrencyCodes(true),
            [$store->getCurrentCurrencyCode(), $store->getDefaultCurrencyCode()]
        ));

        $rates = [];
        foreach ($currencyCodes as $currencyCode) {
            $rate = (float) $baseCurrency->getRate($currencyCode);
            if ($rate > 0) {
                $rates[$currencyCode] = $rate;
            }
        }
        return $rates;
    }

    /**
     * Gets multiprice data for a product across all allowed currencies and customer groups.
     *
     * Returns a map where keys are currency codes (e.g., 'USD') or currency codes with customer group IDs
     * (e.g., 'USD_4'), and values are arrays with price information.
     * Example: [
     *   'USD' => ['price' => 26, 'sale_price' => 24],
     *   'USD_4' => ['price' => 24, 'sale_price' => 24],
     *   'EUR' => ['price' => 24, 'sale_price' => 22]
     * ]
     *
     * Only tier prices with quantity equal to 1 are considered customer group prices;
     * tier prices with other quantities are filtered out.
     *
     * @param ProductInterface $product Product to get prices for.
     * @param Store $store Store to get prices for.
     * @param array $rates Map of currency code => rate from the base currency.
     * @param float $basePrice Product price in the base currency.
     * @param float $baseSpecialPrice Product special price in the base currency.
     * @return array Map of pricenames to price arrays with 'price' and 'sale_price' keys.
     */
    private function getProductMultiprice($product, $store, array $rates, $basePrice, $baseSpecialPrice): array
    {
        $multiprice = [];

        $allowedCurrencies = array_values(array_filter(
            $store->getAvailableCurrencyCodes(true),
            function ($currencyCode) use ($rates) {
                return isset($rates[$currencyCode]);
            }
        ));
        if (empty($allowedCurrencies)) {
            return $multiprice;
        }

        // Generate prices for each currency
        $this->fillMultipriceForCurrencies($multiprice, $allowedCurrencies, $rates, $basePrice, $baseSpecialPrice);

        // Generate prices for each currency and customer group combination
        $tierPricesByCustomerGroup = $this->getTierPricesByCustomerGroup($product);
        foreach ($tierPricesByCustomerGroup as $customerGroupId => $tierPriceValue) {
            $this->fillMultipriceForCurrencies(
                $multiprice,
                $allowedCurrencies,
                $rates,
                $tierPriceValue,
                null,
                $customerGroupId
            );
        }

        return $multiprice;
    }

    /**
     * Fills multiprice entries for all allowed currencies (converts price and sets sale_price).
     *
     * @param array $multiprice Map to fill (by reference).
     * @param array $allowedCurrencies Currency codes, all of them present in $rates.
     * @param array $rates Currency code => rate from base.
     * @param float $priceValue Price in base currency to convert.
     * @param float|null $salePriceValue Sale price in base currency to convert;
     *                   null to reuse existing sale_price per currency (e.g. tier case).
     * @param int|string|null $priceName If set, multiprice key is "{currencyCode}_{priceName}";
     *                        otherwise key is currency code.
     */
    private function fillMultipriceForCurrencies(
        array &$multiprice,
        array $allowedCurrencies,
        array $rates,
        float $priceValue,
        $salePriceValue = null,
        $priceName = null
    ): void {
        foreach ($allowedCurrencies as $currencyCode) {
            $key = ($priceName !== null) ? $currencyCode . '_' . $priceName : $currencyCode;
            $multiprice[$key] = [
                'price' => round($priceValue * $rates[$currencyCode], 2),
                'sale_price' => ($salePriceValue !== null)
                    ? round($salePriceValue * $rates[$currencyCode], 2)
                    : $multiprice[$currencyCode]['sale_price']
            ];
        }
    }

    /**
     * Gets tier prices with quantity 1 per customer group (customer group prices).
     * For simple products: returns the product's own tier prices (qty=1).
     * For grouped products: returns the minimum tier price (qty=1) across all enabled
     * associated products per customer group.
     *
     * @param ProductInterface $product Product to get tier prices for.
     * @return array<int, float> Map of customer_group_id => tier price value in base currency.
     */
    private function getTierPricesByCustomerGroup(ProductInterface $product): array
    {
        if ($product->getTypeId() === GroupedType::TYPE_CODE) {
            return $this->getGroupedProductTierPricesByCustomerGroup($product);
        }

        $result = [];
        $tierPrices = $product->getTierPrices();
        foreach ($tierPrices as $tierPrice) {
            if ((float) $tierPrice['qty'] !== 1.0) {
                continue;
            }
            $customerGroupId = (int) $tierPrice['customer_group_id'];
            $value = (float) $tierPrice['value'];
            $result[$customerGroupId] = $value;
        }
        return $result;
    }

    /**
     * Gets minimum tier price (qty=1) per customer group across all enabled associated products.
     *
     * @param ProductInterface $groupedProduct Grouped product.
     * @return array<int, float> Map of customer_group_id => minimum tier price in base currency.
     */
    private function getGroupedProductTierPricesByCustomerGroup(ProductInterface $groupedProduct): array
    {
        $minByCustomerGroup = [];
        $associatedProducts = $groupedProduct->getTypeInstance()->getAssociatedProducts($groupedProduct);
        $associatedProducts = array_filter($associatedProducts, function ($child) {
            return $child && (int) $child->getStatus() === Status::STATUS_ENABLED;
        });

        foreach ($associatedProducts as $child) {
            $tierPrices = $child->getTierPrices();
            foreach ($tierPrices as $tierPrice) {
                if ((float) $tierPrice['qty'] !== 1.0) {
                    continue;
                }
                $customerGroupId = (int) $tierPrice['customer_group_id'];
                $value = (float) $tierPrice['value'];
                if (!isset($minByCustomerGroup[$customerGroupId]) || $value < $minByCustomerGroup[$customerGroupId]) {
                    $minByCustomerGroup[$customerGroupId] = $value;
                }
            }
        }

        return $minByCustomerGroup;
    }

    /**
     * Gets all images links for a product from its media gallery.
     *
     * Returns an array of image URLs as strings, resized according to the configured image size.
     * If no image size is configured (null or empty), returns original image URLs.
     * Example: ['https://example.com/media/catalog/product/1.jpg', 'https://example.com/media/catalog/product/2.jpg']
     *
     * @param ProductInterface $product Product to get images links for.
     * @param string|null $imageSize Image size identifier (e.g., 'df_small', 'df_base') or null for original size.
     * @return array Array of image URLs as strings.
     */
    private function getProductImagesLinks(ProductInterface $product, ?string $imageSize): array
    {
        $imageLinks = [];
        $mediaGalleryEntries = $product->getMediaGalleryEntries();
    
        if (empty($mediaGalleryEntries)) {
            return $imageLinks;
        }

        $imageHelper = $this->imageHelperFactory->create();
    
        foreach ($mediaGalleryEntries as $entry) {

            if ($entry->getMediaType() !== 'image' || $entry->isDisabled()) {
                continue;
            }
    
            $file = $entry->getFile();
            if (!$file) {
                continue;
            }
    
            $imageId = !empty($imageSize) ? $imageSize : '';
            $imageUrl = $imageHelper
                ->init($product, $imageId)
                ->setImageFile($file)
                ->getUrl();
        
            if (strpos($imageUrl, '/placeholder/') !== false) {
                continue;
            }
            
            $imageLinks[] = $imageUrl;
        }
    
        return $imageLinks;
    }
    
    /**
     * Filters a list of configurable product link IDs to return only those that are enabled.
     *
     * Loads each product by ID and checks its status. Only products with status `STATUS_ENABLED`
     * are included in the returned array.
     *
     * @param int[]|null $configurableLinksIds Array of product IDs or null.
     * @return int[] Array of enabled product IDs.
     */
    private function getEnabledConfigurableLinks($configurableLinksIds)
    {
        if (empty($configurableLinksIds)) {
            return [];
        }

        /* Resolve the enabled status of every linked product in a single query
         * instead of loading each product individually (N+1), which is
         * prohibitively slow for configurables with many variants.
         * Status is read at the current (emulated) store scope so that
         * store-view level overrides are respected, matching the previous
         * getById() behaviour.
         */
        $collection = $this->productCollectionFactory->create();
        $collection->setStoreId((int) $this->storeManager->getStore()->getId());
        $collection->addIdFilter($configurableLinksIds);
        $collection->addAttributeToFilter('status', Status::STATUS_ENABLED);
        $enabledIds = array_flip(array_map('intval', $collection->getAllIds()));

        // Keep the original order of the configurable links.
        $enabledProductIds = [];
        foreach ($configurableLinksIds as $productId) {
            if (isset($enabledIds[(int) $productId])) {
                $enabledProductIds[] = $productId;
            }
        }

        return $enabledProductIds;
    }

    /**
     * Function to remove the excluded custom_attributes.
     *
     * @param ProductInterface $product
     * @return void
     */
    private function removeExcludedCustomAttributes($product)
    {
        foreach ($this->excludedCustomAttributes as $attribute) {
            if (isset($product[$attribute])) {
                unset($product[$attribute]);
            }
        }
    }

    /**
     * Retrieves relevant category information for a set of categories, including their parent categories.
     *
     * This method processes a list of categories (either arrays or objects), extracts their IDs,
     * finds their full paths to include parent categories, and then retrieves a filtered and
     * reduced set of category data (only id, name, and parent id) to minimize payload size.
     *
     * @param array $categories List of categories as arrays or objects implementing getCategoryId().
     * @return mixed[] Array of simplified category data with keys: category_id, entity_id, name, parent_id.
     */
    private function getCategoriesInformation($categories)
    {
        $categoryIds = [];
        foreach ($categories as $category) {
            if (is_array($category)) {
                $categoryIds[$category['category_id']] = true;
            } else {
                $categoryIds[$category->getCategoryId()] = true;
            }
        }

        // Get table name with prefix if it exists
        $catalogCategoryEntityTable = $this->resourceModel->getTable('catalog_category_entity');

        // Load paths of product categories to load their parents
        $connection = $this->resourceModel->getConnection();
        $categoryPaths = $connection->fetchCol(
            $connection->select()
                ->from($catalogCategoryEntityTable, ['path'])
                ->where('entity_id IN (?)', array_keys($categoryIds))
        );

        // Scope category collection with current store Root category
        $storeRootPath = '1/' . $this->storeManager->getStore()->getRootCategoryId() . '/';

        // Keep only categories that belong to the current store root tree.
        $categoryIdsWithParents = array_reduce($categoryPaths, function ($acc, $path) use ($storeRootPath) {
            if (strpos($path, $storeRootPath) !== 0) {
                return $acc;
            }

            $path = substr($path, strlen($storeRootPath));
            $ids = explode('/', $path);
            return array_unique(array_merge($acc, $ids));
        }, []);

        // Obtain the results using only the ids from categories and their parents
        $searchCriteria = $this->searchCriteriaBuilder
            ->addFilter('entity_id', $categoryIdsWithParents, 'in')
            ->addFilter('is_active', '1')
            ->create();

        $categories = $this->categoryListInterface->getList($searchCriteria)->__toArray();
        $categoryUrlSuffix = $this->scopeConfig->getValue(
            'catalog/seo/category_url_suffix',
            \Magento\Store\Model\ScopeInterface::SCOPE_STORE
        );

        // Get just the information needed in order to make the response lighter
        $categoryResults = [];
        foreach ($categories["items"] as $category) {
            $urlPath = $category['url_path'] ?? '';
            if ($categoryUrlSuffix && substr($urlPath, -strlen($categoryUrlSuffix)) != $categoryUrlSuffix) {
                $urlPath .= $categoryUrlSuffix;
            }

            $categoryResults[] = [
                'category_id' => $category['entity_id'],
                'entity_id' => $category['entity_id'],
                'name' => $category['name'],
                'parent_id' => $category['parent_id'],
                'url_path' => $urlPath
            ];
        }

        return $categoryResults;
    }

    /**
     * Formats and enriches configurable product options with attribute codes.
     *
     * This method uses the EAV config to retrieve attribute codes based on attribute IDs
     * and assembles a simplified array of options containing only relevant information.
     *
     * @param \Magento\ConfigurableProduct\Model\Product\Type\Configurable\Attribute[]|null $configurableProductsOptions
     *        Array of configurable product option objects or null.
     *
     * @return mixed[] Each array contains:
     *                 - attribute_id: int
     *                 - label: string
     *                 - code: string (attribute code)
     *                 - product_id: int
     */
    private function updateConfigurableProductOptions($configurableProductsOptions)
    {
        $eavConfig = ObjectManager::getInstance()->get(\Magento\Eav\Model\Config::class);
        $configurableProductsOptionsResult = [];

        if ($configurableProductsOptions != null) {
            foreach ($configurableProductsOptions as $configurableProductOption) {
                $attribute = $eavConfig->getAttribute('catalog_product', $configurableProductOption->getAttributeId());
                $configurableProductsOptionsResult[] = [
                    'attribute_id' => $configurableProductOption->getAttributeId(),
                    'label' => $configurableProductOption->getLabel(),
                    'code' => $attribute->getAttributeCode(),
                    'product_id' => $configurableProductOption->getProductId()
                ];
            }
        }
        return $configurableProductsOptionsResult;
    }
}
