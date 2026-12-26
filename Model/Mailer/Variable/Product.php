<?php
/**
 * Yireo EmailTester for Magento
 *
 * @author      Yireo (https://www.yireo.com/)
 * @copyright   Copyright 2017 Yireo (https://www.yireo.com/)
 * @license     Open Source License (OSL v3)
 */

declare(strict_types = 1);

namespace Yireo\EmailTester2\Model\Mailer\Variable;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\PhraseFactory;
use Magento\Sales\Api\Data\OrderInterface;
use Yireo\EmailTester2\Model\Mailer\VariableInterface;

class Product implements VariableInterface
{
    /**
     * @var int
     */
    private $productId;

    /**
     * @var int
     */
    private $storeId;

    /**
     * @var OrderInterface|null
     */
    private $order = null;

    /**
     * @var ProductRepositoryInterface
     */
    private $productRepository;

    /**
     * @var SearchCriteriaBuilder
     */
    private $searchCriteriaBuilder;

    /**
     * @var PhraseFactory
     */
    private $phraseFactory;

    /**
     * Quote constructor.
     *
     * @param ProductRepositoryInterface $productRepository
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     * @param PhraseFactory $phraseFactory
     * @param CollectionFactory $productCollectionFactory
     */
    public function __construct(
        ProductRepositoryInterface $productRepository,
        SearchCriteriaBuilder $searchCriteriaBuilder,
        PhraseFactory $phraseFactory,
        private readonly CollectionFactory $productCollectionFactory
    ) {
        $this->productRepository = $productRepository;
        $this->searchCriteriaBuilder = $searchCriteriaBuilder;
        $this->phraseFactory = $phraseFactory;
    }

    /**
     * @return ProductInterface
     * @throws NoSuchEntityException
     */
    public function getVariable(): ProductInterface
    {
        $product = $this->getProductById((int)$this->productId);
        if ($product === false && !empty($this->productId)) {
            throw new LocalizedException(__('Product with ID %1 does not exist', $this->productId));
        }

        if ($product === false && empty($this->productId)) {
            $product = $this->getProductFromOrder();
        }

        // Load the first product instead
        if ($product === false) {
            $this->searchCriteriaBuilder->setPageSize(1);
            $searchCriteria = $this->searchCriteriaBuilder->create();
            $products = $this->productRepository->getList($searchCriteria)->getItems();

            if (!empty($products)) {
                $product = array_shift($products);
            }
        }

        if (empty($product)) {
            $phrase = $this->phraseFactory->create(['text' => 'Could not find any product entity']);
            throw new NoSuchEntityException($phrase);
        }

        return $product;
    }

    /**
     * @param int $productId
     *
     * @return bool|ProductInterface
     * @throws NoSuchEntityException
     */
    private function getProductById(int $productId)
    {
        if (empty($productId)) {
            return false;
        }

        try {
            $product = $this->productRepository->getById($productId, false, $this->storeId);
        } catch (NoSuchEntityException $exception) {
            return false;
        }

        if (!$product->getId() > 0) {
            return false;
        }

        return $product;
    }

    public function setOrder(OrderInterface $order)
    {
        $this->order = $order;
    }

    /**
     * @return false|ProductInterface
     */
    private function getProductFromOrder()
    {
        if (!$this->order instanceof OrderInterface) {
            return false;
        }

        $candidateIds = [];
        foreach ((array)$this->order->getItems() as $item) {
            $productId = (int)$item->getProductId();
            if (!$item->getParentItemId() && $productId !== 0) {
                $candidateIds[$productId] = $productId;
            }
        }

        if (count($candidateIds) > 1) {
            // Check existence in bulk, then load only the winner through the store-scoped repository.
            $collection = $this->productCollectionFactory->create();
            if ($this->storeId !== null) {
                $collection->setStoreId($this->storeId);
            }
            $existingIds = $collection->addIdFilter(array_values($candidateIds))->getAllIds();
            $candidateIds = array_intersect($candidateIds, $existingIds);
        }

        $productId = reset($candidateIds);
        return $productId === false ? false : $this->getProductById($productId);
    }

    public function setProductId(int $productId)
    {
        $this->productId = $productId;
    }

    /**
     * This method is called from the VariableBuilder to insert the current Store ID
     *
     * @param $storeId int
     */
    public function setStoreId(int $storeId)
    {
        $this->storeId = $storeId;
    }
}
