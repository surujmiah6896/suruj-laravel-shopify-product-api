<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

class CreateProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'product_type' => 'nullable|string|max:100',
            'vendor' => 'nullable|string|max:100',
            'status' => 'nullable|in:active,draft,archived',

            'variants' => 'nullable|array',
            // 'variants.*.price' => 'required|numeric|min:0',
            // 'variants.*.sku' => 'nullable|string|max:100',
            // 'variants.*.inventory_quantity' => 'nullable|integer|min:0',
            // 'variants.*.options' => 'required|array',
            // 'variants.*.options.Size' => 'nullable|string|max:100',
            // 'variants.*.options.Color' => 'nullable|string|max:100',
            // 'variants.*.options.*' => 'nullable|string|max:100',

            'images' => 'nullable|array',
            'images.*.src' => 'required|url',
            'images.*.alt' => 'nullable|string|max:255',
            'images.*.alt_text' => 'nullable|string|max:255',

            'options' => 'nullable|array',
            // 'options.*.name' => 'required|string|max:100',
            // 'options.*.values' => 'required|array|min:1',
            // 'options.*.values.*' => 'string|max:100',

        ];
    }


    // public function messages(): array
    // {
    //     return [
    //         'variants.required' => 'variant is required',
    //         'variants.*.price' => 'variant price is required',
    //         'variants.*.options' => 'variant options is required'
    //     ];
    // }
}
