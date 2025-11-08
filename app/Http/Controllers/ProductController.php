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

    public function store(CreateProductRequest $request): JsonResponse{
        try {
            $requestData = $request->validate();

            $newProduct = $this->productService->createProduct($requestData);

            return sendResponseWithData('data', $newProduct, true, 'Product Create Successfully', 200);
        } catch (\Exception $e) {

            Log::error('Product create failed'.$e->getMessage());
            return sendResponseWithErrorMessage(false, 'Failed to create product', $e->getMessage(), 500);
        }
    }
}
