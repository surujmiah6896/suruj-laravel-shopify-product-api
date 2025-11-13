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
            $productId = $this->createProduct($productDTO);
            log::info('productId:', ['productId'=>$productId]);

            //create variants for this product
            $variants = $this->createProductVariants($productId, $productDTO->variants);
            log::info('variants:', ['variants' => $variants]);
            
            //create product images
            $images = $this->createProductImages($productId, $productDTO->images);
            log::info('images:', ['images' => $images]);

            if($productId && $variants && $images){
                $data = [
                    'id' => $productId
                ];
                return $data;
            }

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
     * @title- create product variants
     * @params productId and variants
     * @return Boolean
     */
    private function createProductVariants(string $productId, array $variants)
    {
        if (empty($variants)) {
            return true;
        }

        try {
            $locationId = $this->getLocationId();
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

            if (isset($res['errors'])) {
                throw new \Exception('Product variant create failed: ' . json_encode($res['errors']));
            }

            if (
                isset($res['data']['productVariantsBulkCreate']['userErrors']) &&
                !empty($res['data']['productVariantsBulkCreate']['userErrors'])
            ) {
                throw new \Exception('bulk variant create errors: ' . json_encode($res['data']['productCreate']['userErrors']));
            }

            $createdVariants = $res['data']['productVariantsBulkCreate']['productVariants'] ?? [];

            if(!empty($createdVariants) && count($createdVariants) > 0){
                return true;
            }else{
                return false;
            }

        } catch (\Exception $e) {
            throw $e;
        }
    }

    /**
     * @title - create string of variants
     * @params variants and locationId
     * @return string of variants
     */
    private function createVariantsString(array $variants, $locationId){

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
     * @title - create products images
     * @params productId and images
     * @return boolean
     */
    private function createProductImages(string $productId, array $images){
        if (empty($images)) {
            return true;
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

        if (isset($res['errors'])) {
            throw new \Exception('Product images create failed: ' . json_encode($res['errors']));
        }

        if (
            isset($res['data']['productCreateMedia']['userErrors']) &&
            !empty($res['data']['productCreateMedia']['userErrors'])
        ) {
            throw new \Exception('bulk images create errors: ' . json_encode($res['data']['productCreate']['userErrors']));
        }

        $createdImages = $res['data']['productCreateMedia']['media'] ?? [];

        if (!empty($createdImages) && count($createdImages) > 0) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * @title - create image sting
     * @params images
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
     * @title- get locationId
     * @return id
     */
    private function getLocationId()
    {
        $query = '
                {locations(first:10){
                    edges{
                        node{
                            id
                            name
                            isActive
                        }
                    }
                }}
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
    private function sendRequest(string $mutation)
    {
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
