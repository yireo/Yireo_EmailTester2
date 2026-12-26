<?php declare(strict_types=1);
/**
 * Yireo EmailTester for Magento
 *
 * @author      Yireo (https://www.yireo.com/)
 * @copyright   Copyright 2017 Yireo (https://www.yireo.com/)
 * @license     Open Source License (OSL v3)
 */

namespace Yireo\EmailTester2\Model\Mailer\Variable;

use Exception;
use Throwable;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\LayoutFactory;
use Magento\ProductAlert\Block\Email\AbstractEmail;
use Magento\ProductAlert\Block\Email\Price;
use Magento\ProductAlert\Block\Email\Stock;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Store\Api\StoreRepositoryInterface;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;
use Yireo\EmailTester2\Model\Mailer\VariablesInterface;

class AlertGrid implements VariablesInterface
{
    /**
     * @var OrderInterface
     */
    private $order;

    /**
     * @var string
     */
    private $template;

    /**
     * @var string
     */
    private $templateCode = '';

    /**
     * @var State
     */
    private $appState;

    /**
     * @var LayoutFactory
     */
    private $layoutFactory;

    /**
     * @var int
     */
    private $storeId = 0;

    /**
     * @var StoreRepositoryInterface
     */
    private $storeRepository;

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @var DesignInterface
     */
    private $design;

    /**
     * AlertGrid constructor.
     * @param State $appState
     * @param StoreRepositoryInterface $storeRepository
     * @param LayoutFactory $layoutFactory
     * @param ScopeConfigInterface $scopeConfig
     * @param DesignInterface $design
     * @param CollectionFactory $productCollectionFactory
     * @param LoggerInterface $logger
     */
    public function __construct(
        State $appState,
        StoreRepositoryInterface $storeRepository,
        LayoutFactory $layoutFactory,
        ScopeConfigInterface $scopeConfig,
        DesignInterface $design,
        private readonly CollectionFactory $productCollectionFactory,
        private readonly LoggerInterface $logger
    ) {
        $this->appState = $appState;
        $this->storeRepository = $storeRepository;
        $this->layoutFactory = $layoutFactory;
        $this->scopeConfig = $scopeConfig;
        $this->design = $design;
    }

    /**
     *
     * @return array
     * @throws Exception
     */
    public function getVariables(): array
    {
        $variables = [];
        $variables['alertGrid'] = $this->getAlertGrid();

        return $variables;
    }

    /**
     *
     * @return string
     * @throws Exception
     */
    private function getAlertGrid(): string
    {
        $store = $this->storeRepository->getById($this->storeId);
        $layoutFactory = $this->layoutFactory;

        $themeId = $this->scopeConfig->getValue(DesignInterface::XML_PATH_THEME_ID, ScopeInterface::SCOPE_STORE, $store);
        if (!$themeId) {
            $themeId = $this->design->getConfigurationDesignTheme(Area::AREA_FRONTEND);
        }

        $this->design->setDesignTheme($themeId, Area::AREA_FRONTEND);

        $alertGrid = $this->appState->emulateAreaCode(
            Area::AREA_FRONTEND,
            function () use ($layoutFactory) {
                /** @var AbstractEmail $block */
                $layout = $layoutFactory->create();
                $block = $layout->createBlock($this->getBlockClass());

                $this->addOrderProducts($block);

                try {
                    return $block->toHtml();
                } catch (Throwable $throwable) {
                    $this->logger->error('Yireo_EmailTester2: ' . $throwable->getMessage());
                    return '';
                }
            }
        );

        return (string)$alertGrid;
    }

    /**
     * Add the order items in their original order, including repeated products.
     */
    private function addOrderProducts(AbstractEmail $block): void
    {
        $items = $this->order ? $this->order->getItems() : [];
        if (!$items) {
            return;
        }

        $productIds = [];
        foreach ($items as $item) {
            $productIds[] = (int)$item->getProductId();
        }

        // Use the current store's attributes, as with a repository lookup without a store ID.
        $products = $this->productCollectionFactory->create()
            ->addIdFilter(array_unique($productIds))
            ->addAttributeToSelect('*')
            ->getItems();
        foreach ($productIds as $productId) {
            $product = $products[$productId] ?? null;
            if ($product === null) {
                throw new NoSuchEntityException(
                    __("The product that was requested doesn't exist. Verify the product and try again.")
                );
            }
            if (!$product->getShortDescription()) {
                $product->setShortDescription('');
            }
            $block->addProduct($product);
        }
    }

    /**
     *
     * @return string
     */
    private function getBlockClass(): string
    {
        $code = $this->templateCode !== '' ? $this->templateCode : (string)$this->template;

        if (strstr($code, 'stock')) {
            return Stock::class;
        }

        return Price::class;
    }

    /**
     *
     * @param int $storeId
     */
    public function setStoreId(int $storeId)
    {
        $this->storeId = $storeId;
    }

    /**
     *
     * @param OrderInterface $order
     */
    public function setOrder(OrderInterface $order)
    {
        $this->order = $order;
    }

    /**
     *
     * @param string $template
     */
    public function setTemplate(string $template)
    {
        $this->template = $template;
    }

    /**
     *
     * @param string $templateCode
     */
    public function setTemplateCode(string $templateCode)
    {
        $this->templateCode = $templateCode;
    }
}
