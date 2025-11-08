<?php

namespace App\Services;

use App\DTO\ProductDTO;
use App\Repositories\Product\Contracts\ProductInterface;
use Illuminate\Support\Facades\Log;

class ProductService
{
    private ProductInterface $productRepository;
    /**
     * Create a new class instance.
     */
    public function __construct(ProductInterface $ProductRepository)
    {
        $this->productRepository = $ProductRepository;
    }


    /**
     * create product
     * @params productData
     * @return array
     * @throws Exception
     */

    public function createProduct(array $productData): array{
        try {
            $productDTO = ProductDTO::fromArray($productData);
            return $this->productRepository->create($productDTO);
        } catch (\Exception $e) {
            Log::error('product creation failed: ' . $e->getMessage());
            throw $e;
        }
    }
}
