<?php

namespace App\Repositories\Product;

use App\DTO\ProductDTO;
use App\Repositories\Product\Contracts\ProductInterface;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ServerException;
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


    /**
     * @title- store
     * @params ProductDTO $productDTO
     * @return array
     * @throws Exception
     */
    public function store(ProductDTO $productDTO):array
    {
        try {
            //Create product
            $productId = $this->createProduct($productDTO);

            //create variants for this product
            $variants = $this->createProductVariants($productId, $productDTO->variants);

            //create product images
            $images = $this->createProductImages($productId, $productDTO->images);

            $data = [
                'id' => $productId,
                'variants_created' => $variants,
                'images_uploaded' => $images
            ];

            return $data;

        } catch (Exception $e) {
            Log::error('Product store failed', ['error' => $e->getMessage()]);
            throw new \Exception("Product store failed: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * create product
     * @params ProductDTO $productDTO
     * @return string $productId
     * @throws Exception
     */
    private function createProduct(ProductDTO $productDTO):string
    {
        $mutation = null;
        try{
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

            if (
                isset($res['data']['productCreate']['userErrors']) &&
                !empty($res['data']['productCreate']['userErrors'])
            ) {
                throw new \Exception('Product validation errors: ' . json_encode($res['data']['productCreate']['userErrors']));
            }
            return $res['data']['productCreate']['product']['id'];
        }catch(Exception $e){
            handleLog('Failed product create', $e, $mutation);
            throw new \Exception("Failed product create: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @title - createProductOptions
     * @params array $options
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
     * @title - createProductVariants
     * @params string $productId
     * @params array $variants
     * @return array
     * @throws Exception
     */
    private function createProductVariants(
        string $productId,
        array $variants
        ):array{

        if (empty($variants)) {
            return [];
        }

        $mutation = null;
        try {
            $locationId = $this->getLocationId();
            if (empty($locationId)) {
                throw new \Exception('No valid location ID found');
            }
            $variantsString = $this->createVariantsString($variants, $locationId);
            $mutation = "
                        mutation {
                            productVariantsBulkCreate(
                                productId: \"{$productId}\"
                                variants: {$variantsString}
                            ) {
                                productVariants {
                                    id
                                    title
                                    barcode
                                    price
                                    inventoryQuantity
                                    selectedOptions {
                                        name
                                        value
                                    }
                                    inventoryItem{
                                        sku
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

            if (
                isset($res['data']['productVariantsBulkCreate']['userErrors']) &&
                !empty($res['data']['productVariantsBulkCreate']['userErrors'])
            ) {
                throw new \Exception('bulk variant create errors: ' . json_encode($res['data']['productVariantsBulkCreate']['userErrors']));
            }

            $createdVariants = $res['data']['productVariantsBulkCreate']['productVariants'] ?? [];

            return $createdVariants;

        } catch (\Exception $e) {
            handleLog('Failed to create variants', $e, $mutation, ['product_id' => $productId]);
            throw new \Exception("Failed to create variants: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @title - createStringVariants
     * @description- create variant string for graphql
     * @params array $variants
     * @params string $locationId
     * @return string
     */
    private function createVariantsString(
        array $variants,
        string $locationId
        ):string{

        $variantStrings = array_map(function ($variant) use ($locationId) {
            $price = $variant['price'] ?? '0.00';
            $sku = $variant['sku'] ?? '';
            $inventoryQuantity = $variant['inventory_quantity'] ?? 0;

            $size = $variant['options']['Size'] ?? '';
            $color = $variant['options']['Color'] ?? '';

            $variantString = "{
            price: \"{$this->formatGQLString($price)}\"
            barcode: \"{$this->formatGQLString($sku)}\"";

            $variantString .= "
            optionValues: [";

            $optionValues = [];
                if (!empty($size)) {
                    $optionValues[] = "{
                    name: \"{$this->formatGQLString($size)}\"
                    optionName: \"Size\"
                }";
            }

            if (!empty($color)) {
                $optionValues[] = "{
                    name: \"{$this->formatGQLString($color)}\"
                    optionName: \"Color\"
                }";
            }

            $variantString .= implode(', ', $optionValues);
            $variantString .= "]";

            $variantString .= "
            inventoryItem: {
                sku: \"{$this->formatGQLString($sku)}\"
                tracked: true
            }";

            $variantString .= "
            inventoryQuantities: [
                 {
                     availableQuantity: {$inventoryQuantity}
                     locationId: \"{$locationId}\"
                 }
             ]";

            $variantString .= "
            }";
            return $variantString;
        }, $variants);
        return '[' . implode(', ', $variantStrings) . ']';
    }

    /**
     * @title - createProductsImages
     * @params string productId
     * @params array images
     * @return array
     * @throws Exception
     */
    private function createProductImages(
        string $productId,
        array $images
        ):array{
        $mutation = null;
        try{
            if (empty($images)) {
                return [];
            }
            $imagesString = $this->createImageString($images);

            $mutation = "
                mutation{
                    productCreateMedia(
                        media: {$imagesString}
                        productId: \"{$productId}\"
                    ){
                        media{
                            id
                            ... on MediaImage{
                                status
                                image{
                                    url
                                    altText
                                }
                            }
                        }
                        mediaUserErrors{
                            field
                            message
                        }
                    }
                }
            ";

            $res = $this->sendRequest($mutation);

            if (
                isset($res['data']['productCreateMedia']['userErrors']) &&
                !empty($res['data']['productCreateMedia']['userErrors'])
            ) {
                throw new \Exception('bulk images create errors: ' . json_encode($res['data']['productCreateMedia']['userErrors']));
            }

            $createdImages = $res['data']['productCreateMedia']['media'] ?? [];

            return $createdImages;
        } catch (Exception $e) {
            handleLog('Failed product images create', $e, $mutation);
            throw $e;
        }
    }

    /**
     * @title - createImageSting
     * @description- create image string for graphql
     * @params array images
     * @return string
     */
    private function createImageString(array $images): string{
        $imagesStrings = array_map(function ($image) {
            $src = $image['src'] ?? '';
            $altText = $image['alt'] ?? '';

            $imageString = "{
                alt: \"{$this->formatGQLString($altText)}\"
                mediaContentType: IMAGE
                originalSource: \"{$this->formatGQLString($src)}\"
            }";
            return $imageString;
        }, $images);

        return '[' . implode(', ', $imagesStrings) . ']';
    }


    /**
     * @title- getLocationId
     * @description- get locationId from shopify
     * @return string locationId
     * @throws Exception
     */
    private function getLocationId():string
    {
        $query = null;
        try{
            $query = '
                {
                    locations(first:10){
                        edges{
                            node{
                                id
                                name
                                isActive
                            }
                        }
                    }
                }
                ';

            $res = $this->sendRequest($query);

            $locations = $res['data']['locations']['edges'] ?? [];
            if (empty($locations)) {
                throw new \Exception('not found locations');
            }

            foreach ($locations as $location) {
                if ($location['node']['isActive']) {
                    return $location['node']['id'];
                }
            }

            return $locations[0]['node']['id'];
        } catch (Exception $e) {
            handleLog('Failed get locationId', $e, $query);
            throw $e;
        }
    }

    /**
     * @title- formatGQLString
     * @description - format string for graphql
     * @params string $data
     * @return string $data
     */
    private function formatGQLString(string $data): string
    {
        return addcslashes($data, "\"\\\n\r\t");
    }

    /**
     * @title - sendRequest
     * @description - send request for graphql
     * @params String mutation
     * @return array $responseData
     * @throws Exception
     */
    private function sendRequest(string $mutation):array
    {
        try{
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

            if (isset($responseData['errors'])) {
                Log::error('GraphQL errors in Shopify API response', [
                    'errors' => $responseData['errors'],
                    'mutation_preview' => substr($mutation, 0, 200) . '...'
                ]);
                throw new Exception('GraphQL errors in response: ' . formatGraphQLErrors($responseData['errors']));
            }

            return $responseData;
        }catch(ClientException $e){
            handleLog('Shopify API client error', $e, $mutation);
            throw new Exception('Shopify API Client error: ' . formatGuzzleException($e,'Client error'), 0, $e);
        }catch(ServerException $e){
            handleLog('Shopify API server error', $e, $mutation);
            throw new Exception('Shopify API Server error: ' . formatGuzzleException($e, 'Server error'), 0, $e);
        }catch(ConnectException $e){
            handleLog('Cannot connect to shopify api', $e, $mutation);
            throw new Exception('Cannot connect to shopify api error: ' .$e->getMessage(), 0, $e);
        }catch(RequestException $e){
            handleLog('Shopify API request error', $e, $mutation);
            throw new Exception('shopify api request error: ' . $e->getMessage(), 0, $e);
        }catch(Exception $e){
            handleLog('unexpected error shopify api request', $e, $mutation);
            throw new Exception('unexpected error shopify api request: ' . $e->getMessage(), 0, $e);
        }

    }
}
