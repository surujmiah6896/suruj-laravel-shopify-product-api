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

    public function __construct(Client $client)
    {
        $this->client = $client;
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
            $variants = $this->handleProductVariants($productId, $productDTO->variants);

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
                                }
                                userErrors {
                                    field
                                    message
                                }
                            }
                        }
                    ";

            $res = $this->sendRequest($mutation);

            if (!isset($res['data']['productCreate'])) {
                throw new \Exception('Missing productCreate in Shopify Response: ' . json_encode($res));
            }

            if (
                isset($res['data']['productCreate']['userErrors']) &&
                !empty($res['data']['productCreate']['userErrors'])
            ) {
                throw new \Exception('Product validation errors: ' . json_encode($res['data']['productCreate']['userErrors']));
            }

            if (!isset($res['data']['productCreate']['product']['id'])) {
                throw new \Exception('Missing product ID in Shopify response');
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
     * @title - handleProductVariants
     * @description - existing variants update and create new variants
     * @params - string $productId
     * @params array $variants
     * @return array
     * @throws Exception
     */
    private function handleProductVariants(string $productId, array $variants): array
    {
        try{
            if (empty($variants)) {
                return [];
            }

            $locationId = $this->getLocationId();

            if (empty($locationId)) {
                throw new \Exception('No valid location ID found');
            }

            //Separate variants into existing (to update) and new (to create)
            $existingVariants = $this->getProductVariants($productId);
            list($variantsToUpdate, $variantsToCreate) = $this->categorizeVariants($existingVariants, $variants);

            $results = [];

            //Update existing variants
            if (!empty($variantsToUpdate)) {
                Log::debug('Updating existing variants', ['count' => count($variantsToUpdate)]);
                $updated = $this->updateExistingVariants($productId, $variantsToUpdate, $locationId);
                $results = array_merge($results, $updated);
            }

            //Create new variants
            if (!empty($variantsToCreate)) {
                Log::debug('Creating new variants', ['count' => count($variantsToCreate)]);
                $created = $this->createNewVariants($productId, $variantsToCreate, $locationId);
                $results = array_merge($results, $created);
            }

            return $results;

        }catch(Exception $e){
            handleLog('variants update and create error', $e);
            throw new \Exception("variants update and create error: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @title - Categorize variants for update and create
     * @params - array $existingVariants
     * @params - array $allVariants
     * @return array
     * @throws Exception
     */
    private function categorizeVariants(array $existingVariants, array $allVariants): array
    {
        try{
            $variantsToUpdate = [];
            $variantsToCreate = [];

            foreach ($allVariants as $variant) {
                $matchingVariant = $this->findMatchingVariant($existingVariants, $variant);

                if ($matchingVariant) {
                    $variant['id'] = $matchingVariant['id'];
                    $variantsToUpdate[] = $variant;
                } else {
                    $variantsToCreate[] = $variant;
                }
            }

            Log::debug('Categorized variants', [
                'to_update' => count($variantsToUpdate),
                'to_create' => count($variantsToCreate)
            ]);

            return [$variantsToUpdate, $variantsToCreate];
        }catch(Exception $e){
            handleLog('Categorize variant error', $e);
            throw new \Exception("Categorize variant error: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @title - updateExistingVariants
     * @description - update existing variants
     * @params - string $productId
     * @params- array $variants
     * @params - string $locationId
     * @return - array
     * @throws Exception
     */
    private function updateExistingVariants(string $productId, array $variants, string $locationId):array
    {
        $mutation = null;
        $variant = $this->createUpdateVariantsInput($variants, $locationId);
        try{
            $mutation = "
                mutation {
                    productVariantsBulkUpdate(
                        productId: \"{$productId}\"
                        variants: [" . $variant . "]
                        allowPartialUpdates: true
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

            //inventory separately for updated variants
            $this->setInventoryForVariants($variants, $locationId);

            $res = $this->sendRequest($mutation);

            if (
                isset($res['data']['productVariantsBulkUpdate']['userErrors']) &&
                !empty($res['data']['productVariantsBulkUpdate']['userErrors'])
            ) {
                Log::error('Bulk update errors', ['errors' => $res['data']['productVariantsBulkUpdate']['userErrors']]);
                throw new \Exception('Bulk update errors: ' . json_encode($res['data']['productVariantsBulkUpdate']['userErrors']));
            }

            $updatedVariants = $res['data']['productVariantsBulkUpdate']['productVariants'] ?? [];


            return $updatedVariants;
        }catch(Exception $e){
            handleLog('update Existing Variants error', $e, $mutation);
            throw new \Exception("update Existing Variants error: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @title - setInventoryForVariants
     * @description - Set inventory for variants
     * @params - array $variants
     * @params - string $locationId
     * @throws - Exception
     */
    private function setInventoryForVariants(array $variants, string $locationId)
    {
        try {
            foreach ($variants as $variant) {
                $inventoryQuantity = $variant['inventory_quantity'] ?? 0;

                if ($inventoryQuantity > 0 && isset($variant['id'])) {
                    $this->setVariantInventory($variant['id'], $inventoryQuantity, $locationId);
                }
            }
        } catch (\Exception $e) {
            handleLog('Failed to set inventory for variants', $e);
            throw new \Exception("Failed to set inventory for variants: " . $e->getMessage(), 0, $e);
        }
    }


    /**
     * @title - setVariantInventory
     * @description - Set inventory for a single variant
     * @params  string $variantId
     * @params - int $quantity
     * @params - string $locationId
     * @throws - Exception
     */
    private function setVariantInventory(string $variantId, int $quantity, string $locationId)
    {
        try{
            $inventoryItemId = $this->getInventoryItemId($variantId);

            if (empty($inventoryItemId)) {
                throw new \Exception('No inventory item found for variant');
            }

            //activate inventory at this location
            $this->activateInventoryAtLocation($inventoryItemId, $locationId);

            sleep(1);

            //set the inventory quantity
            $this->setInventoryQuantity($inventoryItemId, $locationId, $quantity);
        }catch(Exception $e){
            handleLog('Failed to set inventory for variants', $e);
            throw new \Exception("Failed to set inventory for variants: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @title - activateInventoryAtLocation
     * @description - activate inventory a specific location
     * @params - string $inventoryItemId
     * @params - string $locationId
     * @params - int $quantity = 0
     * @return - void
     * @throws - Exception
     */
    private function activateInventoryAtLocation(string $inventoryItemId, string $locationId, int $quantity = 0): void
    {
        $mutation = null;
        try{
            $mutation = "
                mutation {
                    inventoryActivate(
                        inventoryItemId: \"{$inventoryItemId}\"
                        locationId: \"{$locationId}\"
                        available: {$quantity}
                    ) {
                        inventoryLevel {
                            id
                            quantities(names: [\"available\"]) {
                                name
                                quantity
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
                isset($res['data']['inventoryActivate']['userErrors']) &&
                !empty($res['data']['inventoryActivate']['userErrors'])
            ) {
                $errors = $res['data']['inventoryActivate']['userErrors'];
                handleLog('Inventory activation errors', $errors);

                //check it's already activated error
                $alreadyActivated = false;
                foreach ($errors as $error) {
                    if (
                        str_contains(strtolower($error['message']), 'already activated') ||
                        str_contains(strtolower($error['message']), 'already exists') ||
                        str_contains(strtolower($error['message']), 'already active')
                    ) {
                        $alreadyActivated = true;
                        break;
                    }
                }

                if (!$alreadyActivated) {
                    throw new \Exception('Inventory activation errors: ' . json_encode($errors));
                } else {
                    Log::debug('Inventory already activated at location', [
                        'inventory_item_id' => $inventoryItemId,
                        'location_id' => $locationId
                    ]);
                }
            } else {
                $quantities = $response['data']['inventoryActivate']['inventoryLevel']['quantities'] ?? [];
                Log::debug('Inventory activated successfully', [
                    'inventory_item_id' => $inventoryItemId,
                    'location_id' => $locationId,
                    'quantities' => $quantities
                ]);
            }
        }catch(Exception $e){
            handleLog('Failed to activate inventory', $e, $mutation);
            throw new \Exception("Failed to activate inventory: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @title - setInventoryQuantity
     * @params - string $inventoryItemId
     * @params - string $locationId
     * @params - int $quantity
     * @throws - Exception
     */
    private function setInventoryQuantity(string $inventoryItemId, string $locationId, int $quantity)
    {
        $mutation = null;
        try{
            $mutation = "
                mutation {
                    inventorySetQuantities(input: {
                        reason: \"correction\"
                        name: \"available\"
                        ignoreCompareQuantity: true
                        quantities: [
                            {
                                inventoryItemId: \"{$inventoryItemId}\"
                                locationId: \"{$locationId}\"
                                quantity: {$quantity}
                            }
                        ]
                    }) {
                        inventoryAdjustmentGroup {
                            createdAt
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
                isset($res['data']['inventorySetQuantities']['userErrors']) &&
                !empty($res['data']['inventorySetQuantities']['userErrors'])
            ) {
                Log::error('Inventory set errors', ['errors' => $res['data']['inventorySetQuantities']['userErrors']]);
                throw new \Exception('Inventory set errors: ' . json_encode($res['data']['inventorySetQuantities']['userErrors']));
            }

        }catch(Exception $e){
            handleLog('Failed to inventory quantity', $e, $mutation);
            throw new \Exception("Failed to inventory quantity: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @title - getInventoryItemId
     * @params - string $variantId
     * @return string
     * @throws Exception
     */
    private function getInventoryItemId(string $variantId): string
    {
        $query = null;
        try{
            $query = '
                query($variantId: ID!) {
                    productVariant(id: $variantId) {
                        inventoryItem {
                            id
                        }
                    }
                }
            ';

            $variables = ['variantId' => $variantId];
            $response = $this->sendRequest($query, $variables);

            return $response['data']['productVariant']['inventoryItem']['id'] ?? '';
        }catch(Exception $e){
            handleLog('Failed to get InventoryItemId', $e, $query);
            throw new \Exception("Failed to get InventoryItemId: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @title - createNewVariants
     * @params - string $productId
     * @params - array $variants
     * @params string $locationId
     * @return array
     * @throws Exception
     */
    private function createNewVariants(string $productId, array $variants, string $locationId): array
    {
        $mutation = null;
        try{
            $variant = $this->createCreateVariantsInput($variants, $locationId);
            $mutation = "
                    mutation {
                        productVariantsBulkCreate(
                            productId: \"{$productId}\"
                            variants: [" . $variant . "]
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
                Log::error('Bulk create errors', ['errors' => $res['data']['productVariantsBulkCreate']['userErrors']]);
                throw new \Exception('Bulk create errors: ' . json_encode($res['data']['productVariantsBulkCreate']['userErrors']));
            }

            return $res['data']['productVariantsBulkCreate']['productVariants'] ?? [];
        }catch(Exception $e){
            handleLog('Failed to create new variants', $e, $mutation);
            throw new \Exception("Failed to create new variants: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @title - createUpdateVariantsInput
     * @description - create input for variant bulkUpdate
     * @params - array $variants
     * @params - string $locationId
     * @return string
     */
    private function createUpdateVariantsInput(array $variants, string $locationId): string
    {
        $variantInputs = array_map(function ($variant) {
            $price = $variant['price'] ?? '0.00';
            $sku = $variant['sku'] ?? '';

            return "{
                id: \"{$variant['id']}\"
                price: \"{$this->formatGQLString((string)$price)}\"
                barcode: \"{$this->formatGQLString($sku)}\"
                inventoryItem: {
                    sku: \"{$this->formatGQLString($sku)}\"
                    tracked: true
                }
            }";
        }, $variants);

        return implode(', ', $variantInputs);
    }

    /**
     * @title - createCreateVariantsInput
     * @description - create input for bulkCreate
     * @params - array $variants
     * @params - string $locationId
     * @return string
     */
    private function createCreateVariantsInput(array $variants, string $locationId): string
    {
        $variantInputs = array_map(function ($variant) use ($locationId) {
            $price = $variant['price'] ?? '0.00';
            $sku = $variant['sku'] ?? '';
            $inventoryQuantity = $variant['inventory_quantity'] ?? 0;

            // Build option values
            $optionValues = [];
            foreach ($variant['options'] as $optionName => $optionValue) {
                if (!empty($optionValue)) {
                    $optionValues[] = "{
                    name: \"{$this->formatGQLString($optionValue)}\"
                    optionName: \"{$this->formatGQLString($optionName)}\"
                }";
                }
            }

            $optionValuesString = implode(', ', $optionValues);

            return "{
            price: \"{$this->formatGQLString((string)$price)}\"
            barcode: \"{$this->formatGQLString($sku)}\"
            optionValues: [{$optionValuesString}]
            inventoryItem: {
                sku: \"{$this->formatGQLString($sku)}\"
                tracked: true
            }
            inventoryQuantities: [
                {
                    availableQuantity: {$inventoryQuantity}
                    locationId: \"{$locationId}\"
                }
            ]
        }";
        }, $variants);

        return implode(', ', $variantInputs);
    }

    /**
     * @title-getProductVariants
     * @description- get all product variants for product
     * @params string $productId
     * @return array $variants
     */
    private function getProductVariants(string $productId): array
    {
        $query = '
            query($productId: ID!) {
                product(id: $productId) {
                    variants(first: 20) {
                        edges {
                            node {
                                id
                                sku
                                price
                                selectedOptions {
                                    name
                                    value
                                }
                            }
                        }
                    }
                }
            }
        ';

        $variables = [
            'productId' => $productId
        ];

        $response = $this->sendRequest($query, $variables);

        $variants = $response['data']['product']['variants']['edges'] ?? [];
        return array_map(function ($edge) {
            return $edge['node'];
        }, $variants);
    }

    /**
     * @title - findMatchingVariant
     * @params - array $existingVariants
     * @params - array $newVariant
     * @return - array
     */
    private function findMatchingVariant(array $existingVariants, array $newVariant): ?array
    {
        $targetOptions = $newVariant['options'];

        foreach ($existingVariants as $existingVariant) {
            $existingOptions = [];

            foreach ($existingVariant['selectedOptions'] as $option) {
                $existingOptions[$option['name']] = $option['value'];
            }

            $match = true;
            foreach ($targetOptions as $key => $value) {
                if (!isset($existingOptions[$key]) || $existingOptions[$key] !== $value) {
                    $match = false;
                    break;
                }
            }

            if ($match && count($targetOptions) === count($existingOptions)) {
                return $existingVariant;
            }
        }

        return null;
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
                isset($res['data']['productCreateMedia']['mediaUserErrors']) &&
                !empty($res['data']['productCreateMedia']['mediaUserErrors'])
            ) {
                throw new \Exception('bulk images create errors: ' . json_encode($res['data']['productCreateMedia']['mediaUserErrors']));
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
     * @params array $variables
     * @return array $responseData
     * @throws Exception
     */
    private function sendRequest(string $query, array $variables = []):array
    {
        try{
            $shopDomain = config('services.shopify.shop_domain');
            $accessToken = config('services.shopify.access_token');
            $apiVersion = config('services.shopify.api_version', '2025-07');

            if (!$shopDomain || !$accessToken) {
                throw new Exception('Shopify configuration missing');
            }

            $payload = ['query' => $query];

            // Add variables if provided
            if (!empty($variables)) {
                $payload['variables'] = $variables;
            }

            $response = $this->client->post("https://{$shopDomain}/admin/api/{$apiVersion}/graphql.json", [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'X-Shopify-Access-Token' => $accessToken,
                ],
                'json' => $payload,
                'timeout' => 30,
                'connect_timeout' => 10,
            ]);

            $responseData = json_decode($response->getBody()->getContents(), true);

            if (isset($responseData['errors'])) {
                Log::error('GraphQL errors in Shopify API response', [
                    'errors' => $responseData['errors'],
                    'query_preview' => substr($query, 0, 200) . '...',
                    'variables' => $variables
                ]);
                throw new Exception('GraphQL errors in response: ' . formatGraphQLErrors($responseData['errors']));
            }

            return $responseData;
        }catch(ClientException $e){
            handleLog('Shopify API client error', $e, $query);
            throw new Exception('Shopify API Client error: ' . formatGuzzleException($e,'Client error'), 0, $e);
        }catch(ServerException $e){
            handleLog('Shopify API server error', $e, $query);
            throw new Exception('Shopify API Server error: ' . formatGuzzleException($e, 'Server error'), 0, $e);
        }catch(ConnectException $e){
            handleLog('Cannot connect to shopify api', $e, $query);
            throw new Exception('Cannot connect to shopify api error: ' .$e->getMessage(), 0, $e);
        }catch(RequestException $e){
            handleLog('Shopify API request error', $e, $query);
            throw new Exception('shopify api request error: ' . $e->getMessage(), 0, $e);
        }catch(Exception $e){
            handleLog('unexpected error shopify api request', $e, $query);
            throw new Exception('unexpected error shopify api request: ' . $e->getMessage(), 0, $e);
        }

    }
}
