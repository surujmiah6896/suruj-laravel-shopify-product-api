<?php

if (!function_exists('sendResponseWithMessage')) {
    function sendResponseWithMessage($status = false, $message = null, $code = 500)
    {
        return response()->json([
            'status' => $status,
            'message' => $message
        ], $code);
    }
}

if (!function_exists('sendResponseWithErrorMessage')) {
    function sendResponseWithErrorMessage($status = false, $message = null, $error = null, $code = 500)
    {
        return response()->json([
            'status' => $status,
            'message' => $message,
            'error' => $error
        ], $code);
    }
}

if (!function_exists('sendResponseWithData')) {
    function sendResponseWithData($dataKey = null, $data = null, $status = false, $message = null, $code = 500)
    {
        return response()->json([
            'status'  => $status,
            'message' => $message,
            $dataKey  => $data ?? [],
        ], $code);
    }
}

if (!function_exists('formatStatus')) {
    function formatStatus(string $status): string
    {
        return match (strtolower($status)) {
            'active' => 'ACTIVE',
            'draft' => 'DRAFT',
            'archived' => 'ARCHIVED',
            default => 'DRAFT'
        };
    }
}
