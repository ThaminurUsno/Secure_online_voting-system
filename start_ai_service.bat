@echo off
REM Starts the local AI service on http://127.0.0.1:5001
cd /d "%~dp0ai_service"
if not exist .venv (
    echo Creating virtual environment...
    python -m venv .venv
)
call .venv\Scripts\activate.bat
pip install -q -r requirements.txt
set AI_TOKEN=dev-token-change-me
python app.py
pause
