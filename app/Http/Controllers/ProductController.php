<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateProductRequest;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ProductController extends Controller
{
    private ProductService $productService;

    public function __construct(ProductService $ProductService)
    {
        $this->productService = $ProductService;
    }

    /**
     * @title - store
     * @description - Create a new product for shopify
     * @params - CreateProductRequest $request
     * @return JsonResponse
     */
    public function store(CreateProductRequest $request): JsonResponse{
        try {
            $requestData = $request->validated();

            //override Config
            $this->overrideConfigFromHeaders($request);

            $newProduct = $this->productService->storeProduct($requestData);

            return sendResponseWithData('data', $newProduct, true, 'Product Create Successfully', 200);
        } catch (\Exception $e) {

            Log::error('Product create failed'.$e->getMessage());
            return sendResponseWithErrorMessage(false, 'Failed to create product', $e->getMessage(), 500);
        }
    }


    /**
     * @title - overrideConfigFromHeaders
     * @params CreateProductRequest $request
     * @return void
     */
    private function overrideConfigFromHeaders(CreateProductRequest $request):void{
        if($request->header('X-Shopify-Access-Token')){
            config(['services.shopify.access_token' => $request->header('X-Shopify-Access-Token')]);
        }
        if ($request->header('X-Shopify-Shop-Domain')) {
            config(['services.shopify.shop_domain' => $request->header('X-Shopify-Shop-Domain')]);
        }
    }
}
