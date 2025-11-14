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
     * @title - store product
     * @params array productData
     * @return array
     * @throws Exception
     */

    public function storeProduct(array $productData): array{
        try {
            $productDTO = ProductDTO::fromArray($productData);
            return $this->productRepository->store($productDTO);
        } catch (\Exception $e) {
            Log::error('product storing failed: ' . $e->getMessage());
            throw new \Exception("product storing failed: " . $e->getMessage(), 0, $e);
        }
    }

}
