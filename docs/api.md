# BlackNET v2 API Documentation

## 📋 Overview

BlackNET v2 provides a comprehensive REST API for managing the botnet simulation platform. The API is designed with security, scalability, and educational value in mind.

### Base URL
```
https://api.blacknet-v2.org/v1
```

### Authentication
All API requests require authentication using JWT tokens in the Authorization header:
```
Authorization: Bearer <jwt_token>
```

## 🔐 Authentication Endpoints

### User Registration
```http
POST /auth/register
Content-Type: application/json

{
  "username": "string",
  "email": "string",
  "password": "string",
  "confirmPassword": "string"
}
```

**Response:**
```json
{
  "success": true,
  "message": "User registered successfully. Please check your email for verification.",
  "userId": "uuid"
}
```

### User Login
```http
POST /auth/login
Content-Type: application/json

{
  "username": "string",
  "password": "string",
  "mfaCode": "string (optional)"
}
```

**Response:**
```json
{
  "success": true,
  "token": "jwt_token",
  "refreshToken": "refresh_token",
  "expiresIn": 3600,
  "user": {
    "id": "uuid",
    "username": "string",
    "role": "string",
    "permissions": ["array"]
  }
}
```

### MFA Setup
```http
POST /auth/mfa/setup
Authorization: Bearer <token>
```

**Response:**
```json
{
  "success": true,
  "secret": "base32_secret",
  "qrCode": "data_url",
  "backupCodes": ["array_of_codes"]
}
```

### Password Reset
```http
POST /auth/password/reset
Content-Type: application/json

{
  "email": "string"
}
```

## 🤖 Client Management Endpoints

### List Clients
```http
GET /clients
Authorization: Bearer <token>
Query Parameters:
  - page: integer (default: 1)
  - limit: integer (default: 50)
  - status: string (online|offline)
  - country: string
```

**Response:**
```json
{
  "success": true,
  "data": {
    "clients": [
      {
        "id": "uuid",
        "clientId": "string",
        "ipAddress": "string",
        "hostname": "string",
        "operatingSystem": "string",
        "country": "string",
        "status": "online|offline",
        "lastSeen": "timestamp",
        "createdAt": "timestamp"
      }
    ],
    "pagination": {
      "page": 1,
      "limit": 50,
      "total": 100,
      "pages": 2
    }
  }
}
```

### Get Client Details
```http
GET /clients/{id}
Authorization: Bearer <token>
```

**Response:**
```json
{
  "success": true,
  "data": {
    "client": {
      "id": "uuid",
      "clientId": "string",
      "ipAddress": "string",
      "hostname": "string",
      "operatingSystem": "string",
      "country": "string",
      "status": "online|offline",
      "lastSeen": "timestamp",
      "createdAt": "timestamp",
      "commands": [
        {
          "id": "uuid",
          "type": "string",
          "status": "pending|executed|failed",
          "result": "string",
          "createdAt": "timestamp"
        }
      ]
    }
  }
}
```

### Update Client Status
```http
PATCH /clients/{id}/status
Authorization: Bearer <token>
Content-Type: application/json

{
  "status": "online|offline"
}
```

## ⚡ Command Execution Endpoints

### Send Command
```http
POST /commands
Authorization: Bearer <token>
Content-Type: application/json

{
  "clientIds": ["uuid1", "uuid2"],
  "command": {
    "type": "shell|ddos|download|message|webpage",
    "parameters": {
      "command": "string (for shell)",
      "target": "string (for ddos)",
      "url": "string (for download/webpage)",
      "message": "string (for message)"
    }
  }
}
```

**Response:**
```json
{
  "success": true,
  "data": {
    "commandId": "uuid",
    "status": "queued",
    "message": "Command queued for execution"
  }
}
```

### Get Command Status
```http
GET /commands/{id}
Authorization: Bearer <token>
```

**Response:**
```json
{
  "success": true,
  "data": {
    "command": {
      "id": "uuid",
      "type": "string",
      "status": "pending|executed|failed",
      "result": "string",
      "executedAt": "timestamp",
      "createdAt": "timestamp"
    }
  }
}
```

### List Commands
```http
GET /commands
Authorization: Bearer <token>
Query Parameters:
  - clientId: uuid
  - status: string
  - page: integer
  - limit: integer
```

## 🦠 Malware Generator Endpoints

### Generate Malware
```http
POST /generator/malware
Authorization: Bearer <token>
Content-Type: application/json

{
  "type": "python|exe|shellcode",
  "platform": "windows|linux|macos",
  "configuration": {
    "serverUrl": "string",
    "clientId": "string",
    "features": ["ddos", "keylogger", "persistence"],
    "antiDetection": {
      "obfuscation": true,
      "polymorphism": true,
      "encryption": true
    }
  }
}
```

**Response:**
```json
{
  "success": true,
  "data": {
    "downloadUrl": "string",
    "expiresAt": "timestamp",
    "fileSize": "number",
    "checksum": "string"
  }
}
```

### Get Generator Templates
```http
GET /generator/templates
Authorization: Bearer <token>
```

**Response:**
```json
{
  "success": true,
  "data": {
    "templates": [
      {
        "id": "uuid",
        "name": "string",
        "description": "string",
        "platform": "string",
        "features": ["array"],
        "createdAt": "timestamp"
      }
    ]
  }
}
```

## 📊 Analytics Endpoints

### Get Dashboard Statistics
```http
GET /analytics/dashboard
Authorization: Bearer <token>
```

**Response:**
```json
{
  "success": true,
  "data": {
    "totalClients": 150,
    "onlineClients": 89,
    "offlineClients": 61,
    "commandsExecuted": 1250,
    "activeCountries": 25,
    "systemHealth": {
      "cpu": 45.2,
      "memory": 67.8,
      "disk": 23.1
    }
  }
}
```

### Get Geographic Distribution
```http
GET /analytics/geography
Authorization: Bearer <token>
```

**Response:**
```json
{
  "success": true,
  "data": {
    "countries": [
      {
        "country": "US",
        "count": 45,
        "percentage": 30.0
      },
      {
        "country": "DE",
        "count": 32,
        "percentage": 21.3
      }
    ]
  }
}
```

## 🔧 System Management Endpoints

### Get System Health
```http
GET /system/health
Authorization: Bearer <token>
```

**Response:**
```json
{
  "success": true,
  "data": {
    "status": "healthy",
    "services": {
      "api": "up",
      "database": "up",
      "cache": "up",
      "malware-generator": "up"
    },
    "uptime": "7d 4h 23m",
    "version": "2.1.0"
  }
}
```

### Get System Logs
```http
GET /system/logs
Authorization: Bearer <token>
Query Parameters:
  - level: string (error|warn|info|debug)
  - service: string
  - from: timestamp
  - to: timestamp
  - limit: integer
```

**Response:**
```json
{
  "success": true,
  "data": {
    "logs": [
      {
        "timestamp": "2024-01-15T10:30:00Z",
        "level": "info",
        "service": "api-gateway",
        "message": "Request processed successfully",
        "requestId": "uuid"
      }
    ]
  }
}
```

## 📋 Error Responses

### Standard Error Format
```json
{
  "success": false,
  "error": {
    "code": "AUTHENTICATION_FAILED",
    "message": "Invalid credentials provided",
    "details": "Username or password is incorrect",
    "timestamp": "2024-01-15T10:30:00Z",
    "requestId": "uuid"
  }
}
```

### Common Error Codes

| Code | HTTP Status | Description |
|------|-------------|-------------|
| `AUTHENTICATION_FAILED` | 401 | Invalid credentials |
| `AUTHORIZATION_FAILED` | 403 | Insufficient permissions |
| `VALIDATION_ERROR` | 400 | Invalid request data |
| `NOT_FOUND` | 404 | Resource not found |
| `RATE_LIMIT_EXCEEDED` | 429 | Too many requests |
| `INTERNAL_SERVER_ERROR` | 500 | Server error |

## 🔒 Security Headers

All API responses include security headers:

```
X-Content-Type-Options: nosniff
X-Frame-Options: DENY
X-XSS-Protection: 1; mode=block
Strict-Transport-Security: max-age=31536000; includeSubDomains
Content-Security-Policy: default-src 'self'
Referrer-Policy: strict-origin-when-cross-origin
```

## 📊 Rate Limits

| Endpoint | Method | Limit | Window |
|----------|--------|-------|--------|
| `/auth/*` | POST | 5 | 15 minutes |
| `/commands` | POST | 100 | 1 hour |
| `/clients` | GET | 1000 | 1 hour |
| `/generator/*` | POST | 10 | 1 hour |
| All others | * | 1000 | 1 hour |

## 🔄 WebSocket Events

### Real-time Updates

**Connect:**
```javascript
const ws = new WebSocket('wss://api.blacknet-v2.org/ws?token=<jwt_token>');
```

**Client Status Update:**
```json
{
  "type": "client.status",
  "data": {
    "clientId": "uuid",
    "status": "online|offline",
    "timestamp": "2024-01-15T10:30:00Z"
  }
}
```

**Command Result:**
```json
{
  "type": "command.result",
  "data": {
    "commandId": "uuid",
    "status": "executed|failed",
    "result": "string",
    "timestamp": "2024-01-15T10:30:00Z"
  }
}
```

## 🧪 Testing

### API Testing Examples

**cURL Example:**
```bash
# Login
curl -X POST https://api.blacknet-v2.org/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"username":"admin","password":"password"}'

# Get clients
curl -X GET https://api.blacknet-v2.org/v1/clients \
  -H "Authorization: Bearer <token>"
```

**JavaScript Example:**
```javascript
// Login
const response = await fetch('/v1/auth/login', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify({ username, password })
});

const { token } = await response.json();

// Get clients
const clients = await fetch('/v1/clients', {
  headers: { 'Authorization': `Bearer ${token}` }
});
```

This API provides a complete interface for managing the BlackNET v2 platform with comprehensive security, monitoring, and educational features.