from fastapi import APIRouter, Request
from fastapi.responses import JSONResponse

from ..services.model_loader import MODEL

router = APIRouter(prefix="/health")


@router.get("/live")
async def live() -> dict:
    return {"status": "live"}


@router.get("/ready")
async def ready(request: Request) -> JSONResponse:
    state = request.app.state
    ready_status = state.load_status == "ready"
    return JSONResponse(
        {"status": state.load_status, **MODEL.metadata()},
        status_code=200 if ready_status else 503,
    )
