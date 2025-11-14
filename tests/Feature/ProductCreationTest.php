<?php

namespace Tests\Feature;

use App\Repositories\Product\Contracts\ProductInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductCreationTest extends TestCase
{
    use RefreshDatabase;

    private array $validProductData;
    private array $requiredHeaders;

    protected function setUp(): void
    {
        parent::setUp();

        //mock valid product data
        $this->validProductData = [
            "title" => "Cotton T-Shirt Premium",
            "description" => "<p>High quality premium cotton t-shirt</p>",
            "vendor" => "My Brand",
            "product_type" => "Apparel",
            "status" => "active",
            "options" => [
                ["name" => "Size", "values" => ["Small", "Medium", "Large"]],
                ["name" => "Color", "values" => ["Red", "Blue"]]
            ],
            "variants" => [
                [
                    "options" => ["Size" => "Small", "Color" => "Blue"],
                    "price" => 19.99,
                    "sku" => "TSHIRT-SM-BLUE",
                    "inventory_quantity" => 50
                ]
            ],
            "images" => [
                [
                    "src" => "https://cdn.shopify.com/s/files/1/0533/2089/files/placeholder-images-image_large.png",
                    "alt" => "T-Shirt"
                ]
            ]
        ];

        //mock required Headers
        $this->requiredHeaders = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'X-Shopify-Access-Token' => 'shpat_test_access_token',
            'X-Shopify-Shop-Domain' => 'test-store.myshopify.com',
        ];

        // mock config data
        config([
            'services.shopify.access_token' => 'shpat_test_access_token',
            'services.shopify.shop_domain' => 'test-store.myshopify.com',
            'services.shopify.api_version' => '2025-07'
        ]);
    }

    //test product create with variants and images
    public function test_it_creates_product_successfully_with_variants_and_images()
    {
        $mockResponses = [
            //create product
            new Response(200, [], json_encode([
                'data' => [
                    'productCreate' => [
                        'product' => [
                            'id' => 'gid://shopify/Product/9144292671727'
                        ],
                        'userErrors' => []
                    ]
                ]
            ])),


            //query location
            new Response(200, [], json_encode([
                'data' => [
                    'locations' => [
                        'edges' => [
                            [
                                'node' => [
                                    'id' => 'gid://shopify/Location/123456789',
                                    'name' => 'Main Location',
                                    'isActive' => true
                                ]
                            ]
                        ]
                    ]
                ]
            ])),


           //create variants
            new Response(200, [], json_encode([
                'data' => [
                    'productVariantsBulkCreate' => [
                        'productVariants' => [
                            [
                                'id' => 'gid://shopify/ProductVariant/47191390978287'
                            ]
                        ],
                        'userErrors' => []
                    ]
                ]
            ])),


            //create image
            new Response(200, [], json_encode([
                'data' => [
                    'productCreateMedia' => [
                        'media' => [
                            [
                                'id' => 'gid://shopify/MediaImage/37366468018415'
                            ]
                        ],
                        'mediaUserErrors' => []
                    ]
                ]
            ])),
        ];

        $mockHandler = new MockHandler($mockResponses);
        $handlerStack = HandlerStack::create($mockHandler);
        $mockClient = new Client(['handler' => $handlerStack]);

        $this->app->instance(Client::class, $mockClient);

        $response = $this->withHeaders($this->requiredHeaders)
            ->postJson('/api/v1/products', $this->validProductData);

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'Product Create Successfully'
            ]);
    }


    //test create product with minimal required data
    public function test_it_creates_product_with_minimal_required_data()
    {
        $minimalData = [
            'title' => 'Minimal Product',
            'variants' => [
                [
                    'options' => ['Size' => 'One Size'],
                    'price' => 9.99
                ]
            ]
        ];

        $mockResponses = [

            //create product
            new Response(200, [], json_encode([
                'data' => [
                    'productCreate' => [
                        'product' => [
                            'id' => 'gid://shopify/Product/123456789'
                        ],
                        'userErrors' => []
                    ]
                ]
            ])),


            //query location
            new Response(200, [], json_encode([
                'data' => [
                    'locations' => [
                        'edges' => [
                            [
                                'node' => [
                                    'id' => 'gid://shopify/Location/123456789',
                                    'name' => 'Main Location',
                                    'isActive' => true
                                ]
                            ]
                        ]
                    ]
                ]
            ])),


            //create variant
            new Response(200, [], json_encode([
                'data' => [
                    'productVariantsBulkCreate' => [
                        'productVariants' => [
                            [
                                'id' => 'gid://shopify/ProductVariant/123456789'
                            ]
                        ],
                        'userErrors' => []
                    ]
                ]
            ])),



            //create image
            new Response(200, [], json_encode([
                'data' => [
                    'productCreateMedia' => [
                        'media' => [],
                        'mediaUserErrors' => []
                    ]
                ]
            ])),
        ];

        $mockHandler = new MockHandler($mockResponses);
        $handlerStack = HandlerStack::create($mockHandler);
        $mockClient = new Client(['handler' => $handlerStack]);

        $this->app->instance(Client::class, $mockClient);

        $response = $this->withHeaders($this->requiredHeaders)
            ->postJson('/api/v1/products', $minimalData);

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'Product Create Successfully'
            ]);
    }

    //test validates required title field
    public function test_it_validates_required_title_field()
    {
        $invalidData = $this->validProductData;
        unset($invalidData['title']);

        $response = $this->withHeaders($this->requiredHeaders)
            ->postJson('/api/v1/products', $invalidData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    }


    //test validates variants required
    public function test_it_validates_variants_are_required()
    {
        $invalidData = $this->validProductData;
        $invalidData['variants'] = [];

        $response = $this->withHeaders($this->requiredHeaders)
            ->postJson('/api/v1/products', $invalidData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['variants'])
            ->assertJsonFragment([
                'message' => 'variant is required'
            ]);
    }

    //test product service handles repository exceptions
    public function test_product_service_handles_repository_exceptions()
    {
        $mockRepository = $this->mock(ProductInterface::class);
        $mockRepository->shouldReceive('store')
            ->andThrow(new \Exception('Repository error'));

        $this->app->instance(ProductInterface::class, $mockRepository);

        $response = $this->withHeaders($this->requiredHeaders)
            ->postJson('/api/v1/products', $this->validProductData);

        $response->assertStatus(500)
            ->assertJson([
                'status' => false,
                'message' => 'Failed to create product'
            ]);
    }

    // test missing required headers
    public function test_it_requires_shopify_headers()
    {
        $response = $this->postJson('/api/v1/products', $this->validProductData);
        $response->assertStatus(500)->assertJson([
            'status' => false,
            'message' => 'Failed to create product'
        ]);;
    }

    //test shopify api errors
    public function test_it_handles_shopify_api_errors()
    {
        $mockHandler = new MockHandler([
            new Response(401, [], json_encode([
                'errors' => [['message' => 'Invalid API token']]
            ]))
        ]);

        $handlerStack = HandlerStack::create($mockHandler);
        $mockClient = new Client(['handler' => $handlerStack]);
        $this->app->instance(Client::class, $mockClient);

        $response = $this->withHeaders($this->requiredHeaders)
            ->postJson('/api/v1/products', $this->validProductData);

        $response->assertStatus(500);
    }
}
