<?php

namespace App\Repositories\Contracts;

use App\DTO\ProductDTO;

interface ProductRepositoryInterface
{
    /**
     * @title-create a product
     * @param array
     * @return array
     * @throws GuzzleException
     */

    public function create(ProductDTO $productDTO) : array;
}
