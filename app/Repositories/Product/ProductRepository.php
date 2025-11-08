<?php

namespace App\Repositories\Product;

use App\DTO\ProductDTO;
use App\Repositories\Product\Contracts\ProductInterface;
use Exception;
use GuzzleHttp\Client;

class ProductRepository implements ProductInterface
{
    private Client $client;
    /**
     * Create a new class instance.
     * create client
     */
    public function __construct()
    {
        $this->client = new Client([
            'timeout' => 30,
            'connect_timeout' => 10,
        ]);
    }

    public function create(ProductDTO $productDTO):array{

        $shopDomain = config('shopify.shopify.shop_domain');
        $accessToken = config('shopify.shopify.access_token');

        if(!$shopDomain || !$accessToken){
            throw new Exception('Shopify configuration missing');
        }



        return [];
    }

}
