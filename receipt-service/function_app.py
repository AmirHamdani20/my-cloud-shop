import azure.functions as func
from datetime import datetime, timezone
import json
import logging
import uuid

app = func.FunctionApp(http_auth_level=func.AuthLevel.ANONYMOUS)

@app.route(route="ProcessOrderReceipt", methods=["POST"])
def ProcessOrderReceipt(req: func.HttpRequest) -> func.HttpResponse:
    logging.info('CloudCart receipt microservice triggered.')

    try:
        req_body = req.get_json()
    except ValueError:
        return func.HttpResponse(
            json.dumps({"status": "error", "message": "Invalid JSON body"}),
            status_code=400,
            mimetype="application/json"
        )

    order_id = req_body.get('order_id')
    user_email = req_body.get('user_email', 'guest@cloudcart.local')
    total_amount = req_body.get('total_amount', 0.0)
    items_count = req_body.get('items_count', 1)

    if not order_id:
        return func.HttpResponse(
            json.dumps({"status": "error", "message": "Missing order_id"}),
            status_code=400,
            mimetype="application/json"
        )

    receipt_token = f"RCPT-{uuid.uuid4().hex[:12].upper()}"
    timestamp = datetime.now(timezone.utc).isoformat()

    receipt_payload = {
        "status": "SUCCESS",
        "service": "CloudCart-Serverless-Python-V2",
        "order_id": order_id,
        "receipt_token": receipt_token,
        "customer_email": user_email,
        "items_processed": items_count,
        "total_charged": float(total_amount),
        "processed_at_utc": timestamp,
        "verification_hash": uuid.uuid4().hex
    }

    return func.HttpResponse(
        json.dumps(receipt_payload),
        status_code=200,
        mimetype="application/json"
    )