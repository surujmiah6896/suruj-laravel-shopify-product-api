<?php

namespace App\Repositories\Product\Contracts;

use App\DTO\ProductDTO;

interface ProductInterface
{
    /**
     * @title-create a product
     * @param array
     * @return array
     * @throws GuzzleException
     */

    public function create(ProductDTO $productDTO) : array;
}
