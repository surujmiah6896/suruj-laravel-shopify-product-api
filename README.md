# Laravel Api Implementation for shopify product

## Overview
A Laravel RESTful API creating products for shopify with variants, images and using GraphQl API and Repository Pattern.

**Developed by:** [Md. Suruj Miah](https://github.com/surujmiah6896) 

## Features
- RESTful API Endpoint for product creation
- Shopify GraphQl Integration - (2025-07 API version)
- Repository Pattern for data abstraction
- Error Handling with Guzzle Exceptions
- Input Validation using Laravel Form Requests
- Unit Testing with PHPUnit and mocked responses
- Multi-store Support via request headers

## Technical Tools

* Laravel (PHP Framework)
* GuzzleHTTP (HTTP Client)
* Shopify Admin GraphQl API
* PHPUnit for Test
* Repository Pattern and DTO Pattern

## Security Features
- Token-based Authentication via request headers
- input validation using Form Requests
- Error Logging for debugging
- Timeout configuration for api calls

## Performance
- API Timeout: 30 seconds
- Connection Timeout: 10 seconds
- bulk Operations for variants and images
- Efficient GraphQl Queries


## Install and Setup
1. clone laravel application
```bash
git clone https://github.com/surujmiah6896/suruj-laravel-shopify-product-api.git
```
2. cd suruj-laravel-shopify-product-api
```bash
cd suruj-laravel-shopify-product-api
```
3. install composer
```bash
composer install
```
4. cp .env.example .env
```bash
cp .env.example .env
```
5. key generate
```bash
php artisan key:generate
```

## Shopify setup
Get your credentials from Shopify Partners(https://www.shopify.com/partners):

Admin API Access Token

Shop Domain (your-store.myshopify.com)

## Configuration
Update .env
```env
SHOPIFY_ACCESS_TOKEN=your_access_token_here
SHOPIFY_SHOP_DOMAIN=your-store.myshopify.com
SHOPIFY_API_VERSION=2025-07
```
## Run Tests
```bash
php artisan test
```
## API Endpoint
=> POST /api/v1/products

## Headers
```json
{
  "Accept": "application/json",
  "Content-Type": "application/json",
  "X-Shopify-Access-Token": "your_admin_token",
  "X-Shopify-Shop-Domain": "your-store.myshopify.com"
}
```

## Request Body
```json
{
"title": "Cotton T-Shirt Premium",
"description": "<p>High quality premium cotton t-shirt</p>",
"vendor": "My Brand",
"product_type": "Apparel",
"status": "active",
"options": [
    { 
        "name": "Size", 
        "values": ["Small", "Medium", "Large"] 
    },
    { 
        "name": "Color", 
        "values": ["Red", "Blue"] 
    }
],
"variants": [

    { 
        "options": 
        { 
            "Size": "Small", 
            "Color": "Red" 
        }, 
            "price": 19.99, 
            "sku": "TSHIRT-SM-RED", 
            "inventory_quantity": 100 
    },
    { 
        "options": 
        { 
            "Size": "Small", 
            "Color": "Blue" 
        }, 
        "price": 19.99, 
        "sku": "TSHIRT-SM-BLUE", 
        "inventory_quantity": 50 
    },

    { 
        "options": 
        { 
            "Size": "Medium", 
            "Color": "Red" 
        }, 
        "price": 21.99,
        "sku": "TSHIRT-MD-RED",
        "inventory_quantity": 75
    },

    { 
        "options": 
        { 
            "Size": "Medium", 
            "Color": "Blue" 
        },
        "price": 21.99,
        "sku": "TSHIRT-MD-BLUE",
        "inventory_quantity": 60
    },

    { 
        "options": 
        { 
            "Size": "Large", 
            "Color": "Red" 
        }, 
            "price": 23.99, 
            "sku": "TSHIRT-LG-RED", 
            "inventory_quantity": 40 
    },

    { 
        "options": 
            { 
                "Size": "Large", 
                "Color": "Blue" 
            }, 
            "price": 23.99,
            "sku": "TSHIRT-LG-BLUE", 
            "inventory_quantity": 30 
    }
],
"images": [
    { 
    "src": "https://cdn.shopify.com/s/files/1/0533/2089/files/placeholder-images-image_large.png","alt": "T-Shirt"}
    ]
}

```

## Response Json
```json
{
    "status": true,
    "message": "Product Create Successfully",
    "data": {
        "id": "gid://shopify/Product/9144962121967",
        "variants_created": [
            {
                "id": "gid://shopify/ProductVariant/47195416690927",
                "title": "Small / Red",
                "barcode": "TSHIRT-SM-RED",
                "price": "19.99",
                "inventoryQuantity": 100,
                "selectedOptions": [
                    {
                        "name": "Size",
                        "value": "Small"
                    },
                    {
                        "name": "Color",
                        "value": "Red"
                    }
                ],
                "inventoryItem": {
                    "sku": "TSHIRT-SM-RED"
                }
            },
            {
                "id": "gid://shopify/ProductVariant/47195416789231",
                "title": "Small / Blue",
                "barcode": "TSHIRT-SM-BLUE",
                "price": "19.99",
                "inventoryQuantity": 50,
                "selectedOptions": [
                    {
                        "name": "Size",
                        "value": "Small"
                    },
                    {
                        "name": "Color",
                        "value": "Blue"
                    }
                ],
                "inventoryItem": {
                    "sku": "TSHIRT-SM-BLUE"
                }
            },
            {
                "id": "gid://shopify/ProductVariant/47195416821999",
                "title": "Medium / Red",
                "barcode": "TSHIRT-MD-RED",
                "price": "21.99",
                "inventoryQuantity": 75,
                "selectedOptions": [
                    {
                        "name": "Size",
                        "value": "Medium"
                    },
                    {
                        "name": "Color",
                        "value": "Red"
                    }
                ],
                "inventoryItem": {
                    "sku": "TSHIRT-MD-RED"
                }
            },
            {
                "id": "gid://shopify/ProductVariant/47195416854767",
                "title": "Medium / Blue",
                "barcode": "TSHIRT-MD-BLUE",
                "price": "21.99",
                "inventoryQuantity": 60,
                "selectedOptions": [
                    {
                        "name": "Size",
                        "value": "Medium"
                    },
                    {
                        "name": "Color",
                        "value": "Blue"
                    }
                ],
                "inventoryItem": {
                    "sku": "TSHIRT-MD-BLUE"
                }
            },
            {
                "id": "gid://shopify/ProductVariant/47195416887535",
                "title": "Large / Red",
                "barcode": "TSHIRT-LG-RED",
                "price": "23.99",
                "inventoryQuantity": 40,
                "selectedOptions": [
                    {
                        "name": "Size",
                        "value": "Large"
                    },
                    {
                        "name": "Color",
                        "value": "Red"
                    }
                ],
                "inventoryItem": {
                    "sku": "TSHIRT-LG-RED"
                }
            },
            {
                "id": "gid://shopify/ProductVariant/47195416920303",
                "title": "Large / Blue",
                "barcode": "TSHIRT-LG-BLUE",
                "price": "23.99",
                "inventoryQuantity": 30,
                "selectedOptions": [
                    {
                        "name": "Size",
                        "value": "Large"
                    },
                    {
                        "name": "Color",
                        "value": "Blue"
                    }
                ],
                "inventoryItem": {
                    "sku": "TSHIRT-LG-BLUE"
                }
            }
        ],
        "images_uploaded": [
            {
                "id": "gid://shopify/MediaImage/37371634352367",
                "status": "UPLOADED",
                "image": null
            }
        ]
    }
}
```

