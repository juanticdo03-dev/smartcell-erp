<?php
// helpers/validator.php

if (!function_exists('jsonResponseError')) {
    function jsonResponseError(string $message, int $statusCode = 422): void {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'status' => 'error',
            'error' => $message,
            'message' => $message
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

class ApiValidator {
    private array $data;
    private array $errors = [];

    public function __construct(array $data) {
        $this->data = $data;
    }

    public static function make(array $data): self {
        return new self($data);
    }

    public function required(string $field, string $label = ''): self {
        if (isset($this->errors[$field])) {
            return $this;
        }
        $val = $this->data[$field] ?? null;
        if ($val === null || (is_string($val) && trim($val) === '') || (is_array($val) && empty($val))) {
            $this->errors[$field] = $label !== '' ? $label : "El campo '{$field}' es obligatorio.";
        }
        return $this;
    }

    public function positiveInt(string $field, bool $allowZero = false): self {
        if (isset($this->errors[$field])) {
            return $this;
        }
        if (isset($this->data[$field])) {
            $val = $this->data[$field];
            if ($val === '' || $val === null) {
                return $this;
            }
            $intVal = filter_var($val, FILTER_VALIDATE_INT);
            if ($intVal === false || ($allowZero ? $intVal < 0 : $intVal <= 0)) {
                $this->errors[$field] = "El campo '{$field}' debe ser un entero " . ($allowZero ? "mayor o igual a 0." : "positivo mayor a 0.");
            }
        }
        return $this;
    }

    public function decimal(string $field, bool $allowZero = false): self {
        if (isset($this->errors[$field])) {
            return $this;
        }
        if (isset($this->data[$field])) {
            $val = $this->data[$field];
            if ($val === '' || $val === null) {
                return $this;
            }
            if (!is_numeric($val) || (float)$val < 0 || (!$allowZero && (float)$val == 0)) {
                $this->errors[$field] = "El campo '{$field}' debe ser un importe decimal válido " . ($allowZero ? ">= 0." : "> 0.");
            }
        }
        return $this;
    }

    public function inArray(string $field, array $allowed): self {
        if (isset($this->errors[$field])) {
            return $this;
        }
        if (isset($this->data[$field])) {
            $val = $this->data[$field];
            if ($val === '' || $val === null) {
                return $this;
            }
            if (!in_array($val, $allowed, true)) {
                $this->errors[$field] = "El valor del campo '{$field}' no es válido.";
            }
        }
        return $this;
    }

    public function validate(): void {
        if (!empty($this->errors)) {
            $firstError = reset($this->errors);
            jsonResponseError($firstError, 422);
        }
    }
}
