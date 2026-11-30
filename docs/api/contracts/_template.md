# API contract — <module>
Owner: <slot> · Status: draft / agreed / implemented

## <METHOD> /api/v1/<resource>
- **Role(s):** 
- **Request:** query/body JSON
```json
{}
```
- **Success (200/201):**
```json
{ "ok": true, "data": {}, "meta": {} }
```
- **Errors:** `400 VALIDATION_FAILED`, `401 UNAUTHENTICATED`, `403 FORBIDDEN`, `404 NOT_FOUND`, `409 CONFLICT`, `423 LOCKED`
```json
{ "ok": false, "error": { "code": "VALIDATION_FAILED", "message": "…", "fields": {} } }
```
- **Mock file:** `public/assets/mock/<module>/<name>.json`
