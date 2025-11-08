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

if (!function_exists('formatGQLString')) {
    function formatGQLString(string $data): string
    {
        return addslashes($data);
    }
}
