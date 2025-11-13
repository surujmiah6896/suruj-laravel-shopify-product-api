<?php

namespace App\Repositories\Product\Contracts;

use App\DTO\ProductDTO;

interface ProductInterface
{
    /**
     * @store a product
     * @param array
     * @return array
     * @throws GuzzleException
     */

    public function store(ProductDTO $productDTO):array;

}
