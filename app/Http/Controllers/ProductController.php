<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateProductRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ProductController extends Controller
{
    public function store(CreateProductRequest $request): JsonResponse{
        try {
            
            return sendResponseWithMessage(true, 'Product Create Successfully', 200);
        } catch (\Exception $e) {

            Log::error('Product create failed'.$e->getMessage());
            return sendResponseWithErrorMessage(false, 'Failed to create product', $e->getMessage(), 500);
        }
    }
}
