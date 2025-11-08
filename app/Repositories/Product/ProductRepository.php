<?php

namespace App\Repositories\Product;

use App\DTO\ProductDTO;
use App\Repositories\Product\Contracts\ProductInterface;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\Log;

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
        try {
            $shopDomain = config('shopify.shopify.shop_domain');
            $accessToken = config('shopify.shopify.access_token');
            $apiVersion = config('shopify.shopify.api_version');

            if(!$shopDomain || !$accessToken){
                throw new Exception('Shopify configuration missing');
            }

            $graphqlQuery = $this->createProductMutation($productDTO);

            $response = $this->client->post("https://{$shopDomain}/admin/api/{$apiVersion}/graphql.json", [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'X-Shopify-Access-Token' => $accessToken,
                ],
                'json' => ['query' => $graphqlQuery],
            ]);

            $responseData = json_decode($response->getBody()->getContents(), true);

            if (isset($responseData['errors'])) {
                Log::error('Shopify API Error', ['errors' => $responseData['errors']]);
                throw new \Exception('Shopify API Error: ' . json_encode($responseData['errors']));
            }

            if (isset($responseData['data']['productCreate']['userErrors']) &&
                !empty($responseData['data']['productCreate']['userErrors'])
            ){
                Log::error('Shopify User Errors', ['errors' => $responseData['data']['productCreate']['userErrors']]);
                throw new \Exception('Shopify Validation Errors: ' . json_encode($responseData['data']['productCreate']['userErrors']));
            }

            return $responseData['data']['productCreate']['product'] ?? [];

        } catch (GuzzleException $e) {
            Log::error('Guzzle Exception: ' . $e->getMessage());
            throw new \Exception('Shopify API Error: ' . $e->getMessage());
        }

    }

    /**
     * create product mutation
     * @params product
     * return mutation string
     */

    private function createProductMutation(ProductDTO $productDTO): string{
        $variants = $this->createVariantsForGQL($productDTO->variants);
        $images = $this->createImagesForGQL($productDTO->images);
        $options = $this->createOptionsForGQL($productDTO->options);

        return "
            mutation {
                productCreate(input: {
                    title: \"". formatGQLString($productDTO->title). "\"
                    descriptionHtml: \"". formatGQLString($productDTO->description). "\"
                    productType: \"". formatGQLString($productDTO->product_type). "\"
                    vendor: \"". formatGQLString($productDTO->vendor)."\"
                    status: {$productDTO->status}
                    variants: [{$variants}]
                    images: [{$images}]
                    options: [{$options}]
                }) {
                    product {
                        id
                        title
                        descriptionHtml
                        productType
                        vendor
                        status
                        variants(first: 10) {
                            edges {
                                node {
                                    id
                                    title
                                    price
                                    sku
                                    inventoryQuantity
                                    selectedOptions {
                                        name
                                        value
                                    }
                                }
                            }
                        }
                        images(first: 10) {
                            edges {
                                node {
                                    id
                                    src
                                    altText
                                }
                            }
                        }
                        options {
                            name
                            values
                        }
                    }
                    userErrors {
                        field
                        message
                    }
                }
            }
        ";
    }

    /**
     * create variants for gql
     * convert array to string
     * @params array variants
     * @return string
     */

    private function createVariantsForGQL(array $variants): string{
        return implode(', ', array_map(function ($variant) {
            $price = $variant['price'] ?? '0.00';
            $sku = $variant['sku'] ?? '';
            $inventoryQuantity = $variant['inventory_quantity'] ?? 0;

            $option1 = $variant['options']['Size'] ?? $variant['options']['Color'] ?? '';
            $option2 = isset($variant['options']['Size'], $variant['options']['Color']) ?
                $variant['options']['Color'] : '';
            $option3 = $variant['options']['Material'] ?? $variant['options']['Style'] ?? '';

            return "{
                price: \"{$price}\"
                sku: \"".($sku) ."\"
                inventoryQuantities: {
                    availableQuantity: {$inventoryQuantity},
                    locationId: \"gid://shopify/Location/1\"
                }
                option1: \"" . formatGQLString($option1). "\"
                option2: \"" . formatGQLString($option2). "\"
                option3: \"" . formatGQLString($option3). "\"
            }";
        }, $variants));
    }
    /**
     * create images for gql
     * convert array to string
     * @params array images
     * @return string
     */

    private function createImagesForGQL(array $images): string{
        return implode(', ', array_map(
            fn($image) =>
            "{
            src: \"" .formatGQLString($image['src'] ?? '') . "\"
            altText: \"".formatGQLString($image['alt'] ?? '') ."\"
        }",
            $images
        ));
    }

    /**
     * create options for gql
     * convert array to string
     * @params array options
     * @return string
     */

    private function createOptionsForGQL(array $options): string {
        return implode(', ', array_map(
            fn($option) =>
            "{
            name: \"" . formatGQLString($option['name'] ?? '') . "\"
            values: [" . implode(', ', array_map(
                fn($value) => "\"" . formatGQLString($value) . "\"",
                $option['values'] ?? []
            )) . "]
        }",
            $options
        ));
    }



}
