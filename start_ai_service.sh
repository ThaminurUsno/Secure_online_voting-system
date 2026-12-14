#!/usr/bin/env bash
# Starts the local AI service on http://127.0.0.1:5001
cd "$(dirname "$0")/ai_service" || exit 1
[ -d .venv ] || python3 -m venv .venv
source .venv/bin/activate
pip install -q -r requirements.txt
export AI_TOKEN="${AI_TOKEN:-dev-token-change-me}"
python app.py
