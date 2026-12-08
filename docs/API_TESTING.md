# API Testing Guide

## Test the API

Base URL: `http://localhost:8000/api`

### 1. Register a User

```bash
curl -X POST http://localhost:8000/api/auth/register \
  -H "Content-Type: application/json" \
  -d '{
    "name": "Test User",
    "email": "test@example.com",
    "password": "password123",
    "password_confirmation": "password123"
  }'
```

Response:

```json
{
  "user": {...},
  "token": "1|xxxxx",
  "token_type": "Bearer"
}
```

### 2. Login

```bash
curl -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{
    "email": "test@example.com",
    "password": "password123"
  }'
```

### 3. Upload a File

```bash
curl -X POST http://localhost:8000/api/files/upload \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -F "file=@/path/to/your/file.php" \
  -F "language=php"
```

### 4. Generate Tests

```bash
curl -X POST http://localhost:8000/api/tests/generate \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "file_id": 1,
    "framework": "phpunit"
  }'
```

### 5. Check Status

```bash
curl -X GET http://localhost:8000/api/tests/status/JOB_UUID \
  -H "Authorization: Bearer YOUR_TOKEN"
```

### 6. Download Result

```bash
curl -X GET http://localhost:8000/api/tests/download/JOB_UUID \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -o generated_test.php
```

### 7. Check Health

```bash
curl -X GET http://localhost:8000/api/system/health
```

### 8. Get Plans

```bash
curl -X GET http://localhost:8000/api/billing/plans \
  -H "Authorization: Bearer YOUR_TOKEN"
```

## Start Queue Worker

In a separate terminal:

```bash
cd /home/ahmad/Ahmad/Good-Stuff/ai_test_generator
php artisan queue:work
```

## Sample PHP File for Testing

Create a file `sample.php`:

```php
<?php

class Calculator
{
    public function add($a, $b)
    {
        return $a + $b;
    }

    public function subtract($a, $b)
    {
        return $a - $b;
    }

    public function multiply($a, $b)
    {
        return $a * $b;
    }

    public function divide($a, $b)
    {
        if ($b == 0) {
            throw new InvalidArgumentException('Division by zero');
        }
        return $a / $b;
    }
}
```

Upload this file and generate tests!
