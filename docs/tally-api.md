# Tizzy ↔ Tally REST API

Share this document + API key with the Tally team.

## Base URL

- Staging: `https://stagingsuperadmin.tizzygroup.com/api/tally`
- Production: `https://<your-production-domain>/api/tally`

## Authentication

Every request must include the **Tally API key** from server `.env` (`TALLY_API_KEY`).

This is **not** a CRM employee login token. Using a CRM Bearer token returns `401 Unauthorized`.

```http
Authorization: Bearer <TALLY_API_KEY>
Accept: application/json
Content-Type: application/json
```

Alternate headers (also accepted):

```http
X-Tally-Api-Key: <TALLY_API_KEY>
```

```http
X-Api-Key: <TALLY_API_KEY>
```

### Postman (import files)

Share these two files with the Tally team:

| File | Purpose |
|------|---------|
| `docs/postman/Tizzy-Tally-API.postman_collection.json` | All 4 requests |
| `docs/postman/Tizzy-Tally-Staging.postman_environment.json` | Staging base URL + API key |

**Setup**

1. Postman → **Import** → select both JSON files (or just the collection)  
2. Top-right environment dropdown → **Tizzy Tally — Staging** (optional; key is also on the collection)  
3. Bearer token is **pre-filled** — no need to paste a key  
4. Run requests in order: pending → get one → ack → invoice  

Collection auth: `Authorization: Bearer {{tally_api_key}}` (staging key included by default).  
Do **not** use a CRM employee login token.

### Server setup

```env
TALLY_API_KEY=tly_your_long_random_secret
TALLY_COMPANY=Your Company Name
```

Then clear config cache if used:

```bash
php artisan config:clear
```

| Response | Meaning |
|----------|---------|
| `503` Tally API key is not configured | `TALLY_API_KEY` empty on server |
| `401` Missing Tally API key | Header not sent |
| `401` Invalid Tally API key | Wrong key / CRM token used |

---

## 1) Get pending orders

`GET /orders/pending?limit=50`

### Success `200`

```json
{
  "success": true,
  "message": "Pending orders fetched successfully.",
  "data": {
    "orders": [
      {
        "order_id": 12345,
        "order_no": "ORD-2026-001",
        "source": "partner",
        "order_date": "2026-11-16",
        "customer": {
          "id": 10,
          "name": "ABC Pvt Ltd",
          "gstin": "29AAAAA0000A1Z5",
          "email": "accounts@abc.com",
          "phone": "9999999999",
          "billing_address": "Full address",
          "state": "Karnataka",
          "city": "Bengaluru",
          "pincode": "560001"
        },
        "items": [
          {
            "name": "Plan name",
            "hsn": "",
            "qty": 1,
            "rate": 1000.0,
            "discount": 0.0,
            "gst_rate": 18,
            "taxable_amount": 1000.0,
            "gst_amount": 180.0,
            "line_total": 1180.0
          }
        ],
        "amounts": {
          "subtotal": 1000.0,
          "discount_amount": 0.0,
          "gst_amount": 180.0,
          "total_amount": 1180.0
        },
        "payment_status": "paid",
        "tally_sync_status": "pending",
        "partner_id": 7
      }
    ]
  }
}
```

---

## 2) Get one order

`GET /orders/{order_id}`

### Success `200`

```json
{
  "success": true,
  "message": "Order fetched successfully.",
  "data": {
    "order": { }
  }
}
```

(`order` object same shape as in pending list.)

---

## 3) Acknowledge order (optional)

`POST /orders/{order_id}/ack`

### Body

```json
{
  "tally_ref": "TV-001",
  "status": "received"
}
```

### Success `200`

```json
{
  "success": true,
  "message": "Order acknowledged.",
  "data": {
    "order": { }
  }
}
```

---

## 4) Post invoice back (after invoice created in Tally)

`POST /invoices`

### Body

```json
{
  "order_id": 12345,
  "order_no": "ORD-2026-001",
  "invoice_no": "TI/2026/001",
  "invoice_date": "2026-11-16",
  "tally_ref": "TV-001",
  "irn": null,
  "pdf_url": "https://example.com/invoice.pdf",
  "amounts": {
    "subtotal": 1000.0,
    "gst_amount": 180.0,
    "total_amount": 1180.0
  }
}
```

Notes:
- `invoice_no` is required
- Provide `order_id` **or** `order_no` (at least one)

### Success `200`

```json
{
  "success": true,
  "message": "Invoice saved.",
  "data": {
    "order_id": 12345,
    "order_no": "ORD-2026-001",
    "invoice_no": "TI/2026/001"
  }
}
```

---

## Errors

| HTTP | Meaning |
|------|---------|
| 401 | Invalid / missing API key |
| 404 | Order not found |
| 422 | Validation error |
| 503 | API key not configured on server |
| 500 | Server error |

Example:

```json
{
  "success": false,
  "message": "Unauthorized."
}
```

---

## Which API is for what

| # | Method | Endpoint | Who calls | Purpose |
|---|--------|----------|-----------|---------|
| 1 | `GET` | `/orders/pending` | Tally | Pull new/paid orders from Tizzy that need invoicing in Tally |
| 2 | `GET` | `/orders/{order_id}` | Tally | Fetch full detail for one order (customer, items, amounts) |
| 3 | `POST` | `/orders/{order_id}/ack` | Tally | Confirm Tally received the order (marks sync = synced) — optional |
| 4 | `POST` | `/invoices` | Tally | Push the Tally invoice number back to Tizzy after invoice is created |

Base URL (staging): `https://stagingsuperadmin.tizzygroup.com/api/tally`

### Suggested flow

1. Tally calls `GET /orders/pending` → gets list of orders  
2. Tally creates sales invoice in Tally software  
3. Tally calls `POST /orders/{id}/ack` (optional) → Tizzy marks order synced  
4. Tally calls `POST /invoices` with invoice no / date / amounts → Tizzy saves invoice link  

### Direction of data

```
Tizzy orders  ──GET pending / GET one──►  Tally
Tally ack     ──POST ack──────────────►  Tizzy
Tally invoice ──POST invoices─────────►  Tizzy
```
