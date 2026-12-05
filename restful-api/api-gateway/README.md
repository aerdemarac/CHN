# CHN API Gateway (Raspberry Pi Zero W)

Lightweight FastAPI gateway that exposes `/api/v1/*` and `/docs` over `ngrok`, validates requests, enforces rate limiting, and forwards `HMAC-SHA256` signed requests to the CHN host (`restful-api/v1/`).

## Setup on Raspberry Pi Zero W

1. Pull the repo or copy `api-gateway/` to `~/api-gateway`.
2. Activate your venv and ensure dependencies are installed:
   ```bash
   source ~/api-gateway/.venv/bin/activate
   pip install -r requirements.txt
   ```
3. Configure `.env`:
   ```bash
   cp .env.example .env
   nano .env
   ```
   Set `CHN_BASE_URL=http://<WINDOWS_PC_IP>/CHN/restful-api/v1` and copy `INTERNAL_API_KEY` + `INTERNAL_HMAC_SECRET` from CHN's `config/.env`.
4. Run `uvicorn` and `ngrok`:
   ```bash
   uvicorn main:app --host 0.0.0.0 --port 8000 --workers 1
   ngrok http 8000
   ```
