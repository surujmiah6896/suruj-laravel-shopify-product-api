<?php

namespace App\Repositories\Product;

use App\DTO\ProductDTO;
use App\Repositories\Product\Contracts\ProductInterface;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ProductRepository implements ProductInterface
{
    private Client $client;

    public function __construct()
    {
        $this->client = new Client([
            'timeout' => 30,
            'connect_timeout' => 10,
        ]);
    }

    public function store(ProductDTO $productDTO)
    {
        try {
            //Create product
          return  $productId = $this->createProduct($productDTO);
        } catch (Exception $e) {
            Log::error('Product store failed', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * create product
     * @params ProductDTO
     * @return string productId
     */
    private function createProduct(ProductDTO $productDTO)
    {

        $status = formatStatus($productDTO->status);

        //create product options
        $productOptions = $this->createProductOptions($productDTO->options);

        $mutation = "mutation {
                        productCreate(product: {
                            title: \"{$this->formatGQLString($productDTO->title)}\"
                            descriptionHtml: \"{$this->formatGQLString($productDTO->description)}\"
                            productType: \"{$this->formatGQLString($productDTO->product_type)}\"
                            vendor: \"{$this->formatGQLString($productDTO->vendor)}\"
                            status: {$status}
                            {$productOptions}
                        }) {
                            product {
                                id
                                title
                                descriptionHtml
                                productType
                                vendor
                                status
                                options {
                                    name
                                    optionValues {
                                        name
                                    }
                                }
                            }
                            userErrors {
                                field
                                message
                            }
                        }
                    }
                ";

        $res = $this->sendRequest($mutation);

        if (isset($res['errors'])) {
            throw new \Exception('Product create failed: ' . json_encode($res['errors']));
        }

        if (
            isset($res['data']['productCreate']['userErrors']) &&
            !empty($res['data']['productCreate']['userErrors'])
        ) {
            throw new \Exception('Product validation errors: ' . json_encode($res['data']['productCreate']['userErrors']));
        }
        return $res['data']['productCreate']['product']['id'];
    }

    /**
     * create product options
     * @params Product Options array
     * @return string
     */
    private function createProductOptions(array $options): string
    {
        if (empty($options)) {
            return '';
        }

        $optionInputs = array_map(function ($option) {
            $name = $option['name'] ?? '';
            $values = $option['values'] ?? [];

            $valueInputs = array_map(function ($value) {
                return "{ name: \"{$this->formatGQLString($value)}\" }";
            }, $values);

            $valuesString = '[' . implode(', ', $valueInputs) . ']';

            return "{
                name: \"{$this->formatGQLString($name)}\"
                values: {$valuesString}
            }";

        }, $options);

        $optionsString = implode(', ', $optionInputs);

        return "productOptions: [{$optionsString}]";
    }


    /**
     * @title- format string for GraphQL
     * @params string
     * @return string
     */
    private function formatGQLString(string $string): string
    {
        return addcslashes($string, "\"\\\n\r\t");
    }

    /**
     * sendRequest
     * @params String mutation
     * @return array
     */
    private function sendRequest(string $mutation){
        $shopDomain = config('services.shopify.shop_domain');
        $accessToken = config('services.shopify.access_token');
        $apiVersion = config('services.shopify.api_version', '2025-07');

        if (!$shopDomain || !$accessToken) {
            throw new Exception('Shopify configuration missing');
        }
        
        $response = $this->client->post("https://{$shopDomain}/admin/api/{$apiVersion}/graphql.json", [
            'headers' => [
                'Content-Type' => 'application/json',
                'X-Shopify-Access-Token' => $accessToken,
            ],
            'json' => ['query' => $mutation],
        ]);

        $responseData = json_decode($response->getBody()->getContents(), true);

        return $responseData;
    }
}
