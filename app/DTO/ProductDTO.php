<?php

namespace App\DTO;

class ProductDTO
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        public string $title,
        public string $description,
        public string $vendor,
        public string $product_type,
        public string $status,
        public array $options,
        public array $variants,
        public array $images
    )
    {

    }

    /**
     * create product DTO from array
     * @param array $data
     * @return self
     */

    public static function fromArray(array $data): self{
        $status = match(strtoupper($data['status'] ?? 'DRAFT')){
            'ACTIVE' => 'ACTIVE',
            'DRAFT' => 'DRAFT',
            'ARCHIVED' => 'ARCHIVED',
            default => 'DRAFT'
        };

        return new self(
            title: $data['title'],
            description: $data['description'] ?? '',
            vendor: $data['vendor'] ?? '',
            product_type: $data['product_type'] ?? '',
            status: $status,
            options: $data['options'] ?? [],
            variants: $data['variants'] ?? [],
            images: $data['images'] ?? [],
        );
    }
}
