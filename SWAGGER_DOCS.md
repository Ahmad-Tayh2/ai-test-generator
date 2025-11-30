# API Documentation

The AI Test Generator API includes comprehensive **Swagger/OpenAPI** documentation.

## Accessing the Documentation

Once the server is running, you can access the interactive API documentation at:

**URL:** `http://localhost:8000/api/documentation`

## What's Included

The Swagger UI provides:

-   **Interactive API Explorer**: Test all endpoints directly from your browser
-   **Complete Request/Response Examples**: See exactly what data to send and expect
-   **Authentication Support**: Test authenticated endpoints with Bearer tokens
-   **Schema Definitions**: Full data models for all requests and responses
-   **Grouped by Category**:
    -   Authentication
    -   File Management
    -   Test Generation
    -   Billing
    -   System

## How to Use

### 1. Start the Server

```bash
php artisan serve --host=0.0.0.0 --port=8000
```

### 2. Open Swagger UI

Navigate to: `http://localhost:8000/api/documentation`

### 3. Test Endpoints

#### For Public Endpoints (No Auth Required):

-   `/api/auth/register` - Register new user
-   `/api/auth/login` - Login user
-   `/api/billing/plans` - List available plans
-   `/api/system/health` - System health check
-   `/api/system/models` - List AI models

Just click "Try it out" → Fill in the parameters → Click "Execute"

#### For Protected Endpoints (Auth Required):

1. **Register or Login** using the auth endpoints
2. **Copy the token** from the response
3. **Click "Authorize"** button at the top of Swagger UI
4. **Paste the token** in the format: `<your-token-here>` (without "Bearer")
5. **Click "Authorize"** and then "Close"
6. Now you can test all authenticated endpoints:
    - File upload
    - Test generation
    - Billing operations
    - User profile

## Regenerating Documentation

If you modify API controllers or add new endpoints:

```bash
php artisan l5-swagger:generate
```

This will scan all controllers with OpenAPI annotations and regenerate the documentation.

## Configuration

Swagger configuration is located at:

-   `config/l5-swagger.php` - Main configuration
-   OpenAPI annotations are in each controller file

## Example API Flow

1. **Register**: `POST /api/auth/register`

    ```json
    {
        "name": "John Doe",
        "email": "john@example.com",
        "password": "password123",
        "password_confirmation": "password123"
    }
    ```

2. **Login**: `POST /api/auth/login`

    ```json
    {
        "email": "john@example.com",
        "password": "password123"
    }
    ```

    → Copy the `token` from response

3. **Upload File**: `POST /api/files/upload`

    - Set Authorization: `Bearer <token>`
    - Upload a code file (PHP, JS, TS)

4. **Generate Test**: `POST /api/tests/generate`

    ```json
    {
        "file_id": 1,
        "framework": "phpunit"
    }
    ```

    → Receive `job_id`

5. **Check Status**: `GET /api/tests/status/{job_id}`

6. **Download Test**: `GET /api/tests/download/{job_id}` (when status = completed)

## Alternative: Manual Testing

If you prefer manual testing with curl or Postman, see `API_TESTING.md` for detailed examples.
