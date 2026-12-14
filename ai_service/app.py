"""
Small local REST service used by the PHP application.

Run:  python app.py            (listens on 127.0.0.1:5001)
Env:  AI_TOKEN   shared secret, must match AI_SERVICE_TOKEN in config/config.php
      AI_PORT    port to listen on (default 5001)

It only ever binds to localhost. It has no database access: PHP sends it numbers
(for anomaly scoring) or appeal text (for triage) and it answers with JSON.
"""
import hmac
import os

from flask import Flask, jsonify, request

from anomaly import AnomalyDetector
from triage import TriageModel

app = Flask(__name__)
TOKEN = os.environ.get("AI_TOKEN", "dev-token-change-me")

detector = AnomalyDetector()
triage = TriageModel()


def _authorised():
    supplied = request.headers.get("X-AI-Token", "")
    return hmac.compare_digest(supplied, TOKEN)


@app.before_request
def guard():
    if request.endpoint == "health":
        return None
    if not _authorised():
        return jsonify({"error": "unauthorised"}), 401
    return None


@app.get("/health")
def health():
    return jsonify({
        "status": "ok",
        "anomaly": {"model": detector.info()["model"], "trained_at": detector.trained_at},
        "triage": {"model": triage.info()["model"], "trained_at": triage.trained_at},
    })


@app.get("/info")
def info():
    return jsonify({"anomaly": detector.info(), "triage": triage.info()})


@app.post("/anomaly/score")
def anomaly_score():
    body = request.get_json(silent=True) or {}
    items = body.get("items", [])
    if not isinstance(items, list) or len(items) > 2000:
        return jsonify({"error": "items must be a list of at most 2000 entries"}), 400
    return jsonify({"model": detector.info()["model"], "results": detector.score_many(items)})


@app.post("/anomaly/retrain")
def anomaly_retrain():
    body = request.get_json(silent=True) or {}
    rows = body.get("rows", [])
    if not isinstance(rows, list):
        return jsonify({"error": "rows must be a list"}), 400
    return jsonify(detector.retrain(rows))


@app.post("/triage")
def triage_one():
    body = request.get_json(silent=True) or {}
    text = body.get("text", "")
    if not isinstance(text, str) or not text.strip():
        return jsonify({"error": "text is required"}), 400
    return jsonify(triage.classify(text[:3000], body.get("risk_level")))


@app.post("/triage/retrain")
def triage_retrain():
    body = request.get_json(silent=True) or {}
    samples = body.get("samples", [])
    if not isinstance(samples, list):
        return jsonify({"error": "samples must be a list"}), 400
    return jsonify(triage.retrain(samples))


if __name__ == "__main__":
    port = int(os.environ.get("AI_PORT", "5001"))
    print(f"AI service ready on http://127.0.0.1:{port}")
    app.run(host="127.0.0.1", port=port, debug=False)
