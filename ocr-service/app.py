import asyncio
import hmac
from io import BytesIO
import os
from typing import Annotated

import cv2
import fitz
import numpy as np
import pytesseract
from PIL import Image, UnidentifiedImageError
from fastapi import FastAPI, File, HTTPException, UploadFile
from fastapi.responses import JSONResponse
from pydantic import BaseModel
from pytesseract import Output


MAX_UPLOAD_BYTES = 5 * 1024 * 1024
MAX_PAGES = 5
MAX_IMAGE_PIXELS = 25_000_000
MAX_OUTPUT_CHARACTERS = 200_000
SUPPORTED_TYPES = {"image/jpeg", "image/png", "application/pdf"}

if tesseract_path := os.getenv("TESSERACT_CMD"):
    pytesseract.pytesseract.tesseract_cmd = tesseract_path

app = FastAPI(title="NikahConnect Local Identity OCR", docs_url=None, redoc_url=None)
analysis_slots = asyncio.Semaphore(2)


class AnalysisResult(BaseModel):
    text: str
    page_count: int
    mean_confidence: float | None
    warnings: list[str]


def authorize(authorization: str | None) -> None:
    expected = os.getenv("IDENTITY_OCR_TOKEN", "")
    if len(expected) < 32 or not authorization:
        raise HTTPException(status_code=401, detail="Unauthorized")

    scheme, separator, supplied = authorization.partition(" ")
    if (
        not separator
        or scheme.lower() != "bearer"
        or not hmac.compare_digest(supplied, expected)
    ):
        raise HTTPException(status_code=401, detail="Unauthorized")


@app.middleware("http")
async def authenticate_ocr_request(request, call_next):
    if request.url.path == "/v1/analyze":
        try:
            authorize(request.headers.get("authorization"))
        except HTTPException:
            return JSONResponse(status_code=401, content={"detail": "Unauthorized"})
    return await call_next(request)


def detect_mime(contents: bytes) -> str:
    if contents.startswith(b"\xff\xd8\xff"):
        return "image/jpeg"
    if contents.startswith(b"\x89PNG\r\n\x1a\n"):
        return "image/png"
    if contents.startswith(b"%PDF-"):
        return "application/pdf"
    raise HTTPException(status_code=415, detail="Unsupported document format")


def image_pages(contents: bytes, mime_type: str) -> list[np.ndarray]:
    if mime_type == "application/pdf":
        try:
            document = fitz.open(stream=contents, filetype="pdf")
        except Exception as error:
            raise HTTPException(status_code=415, detail="Invalid PDF document") from error

        with document:
            if document.is_encrypted or not 1 <= document.page_count <= MAX_PAGES:
                raise HTTPException(status_code=422, detail="PDF page count is not supported")

            pages = []
            for page in document:
                width = int(page.rect.width * 1.5)
                height = int(page.rect.height * 1.5)
                if width <= 0 or height <= 0 or width * height > MAX_IMAGE_PIXELS:
                    raise HTTPException(status_code=422, detail="PDF page dimensions are not supported")

                pixmap = page.get_pixmap(matrix=fitz.Matrix(1.5, 1.5), alpha=False)
                image = cv2.imdecode(np.frombuffer(pixmap.tobytes("png"), dtype=np.uint8), cv2.IMREAD_COLOR)
                if image is None:
                    raise HTTPException(status_code=415, detail="Invalid PDF page")
                pages.append(image)
            return pages

    try:
        with Image.open(BytesIO(contents)) as source:
            if source.format not in {"JPEG", "PNG"}:
                raise HTTPException(status_code=415, detail="Unsupported document format")
            if source.width * source.height > MAX_IMAGE_PIXELS:
                raise HTTPException(status_code=422, detail="Image dimensions are not supported")
            source.verify()
    except UnidentifiedImageError as error:
        raise HTTPException(status_code=415, detail="Invalid image document") from error

    image = cv2.imdecode(np.frombuffer(contents, dtype=np.uint8), cv2.IMREAD_COLOR)
    if image is None or image.size == 0:
        raise HTTPException(status_code=415, detail="Invalid image document")
    if image.shape[0] * image.shape[1] > MAX_IMAGE_PIXELS:
        raise HTTPException(status_code=422, detail="Image dimensions are not supported")
    return [image]


def preprocess(image: np.ndarray) -> np.ndarray:
    grayscale = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)
    if max(grayscale.shape) > 5000:
        scale = 5000 / max(grayscale.shape)
        grayscale = cv2.resize(grayscale, None, fx=scale, fy=scale, interpolation=cv2.INTER_AREA)
    elif min(grayscale.shape) < 700:
        scale = min(2.0, 700 / min(grayscale.shape))
        grayscale = cv2.resize(grayscale, None, fx=scale, fy=scale, interpolation=cv2.INTER_CUBIC)

    grayscale = cv2.GaussianBlur(grayscale, (3, 3), 0)
    return cv2.threshold(grayscale, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)[1]


def analyze_contents(contents: bytes, mime_type: str) -> AnalysisResult:
    pages = image_pages(contents, mime_type)
    page_texts: list[str] = []
    confidences: list[float] = []

    try:
        for image in pages:
            data = pytesseract.image_to_data(
                preprocess(image),
                output_type=Output.DICT,
                lang=os.getenv("TESSERACT_LANGUAGES", "eng+fas+pus"),
                config="--psm 6",
                timeout=20,
            )
            words = []
            for word, confidence in zip(data["text"], data["conf"], strict=False):
                cleaned = word.strip()
                if cleaned:
                    words.append(cleaned)
                    try:
                        confidence_value = float(confidence)
                    except (TypeError, ValueError):
                        continue
                    if confidence_value >= 0:
                        confidences.append(confidence_value)
            page_texts.append(" ".join(words))
    except pytesseract.TesseractNotFoundError as error:
        raise HTTPException(status_code=503, detail="OCR engine is unavailable") from error
    except (pytesseract.TesseractError, RuntimeError) as error:
        raise HTTPException(status_code=503, detail="OCR processing failed or timed out") from error

    text = "\n\n".join(page_texts)[:MAX_OUTPUT_CHARACTERS]
    mean_confidence = round(sum(confidences) / len(confidences), 2) if confidences else None
    warnings = []
    if not text:
        warnings.append("no_text_detected")
    elif mean_confidence is not None and mean_confidence < 45:
        warnings.append("low_ocr_confidence")

    return AnalysisResult(
        text=text,
        page_count=len(pages),
        mean_confidence=mean_confidence,
        warnings=warnings,
    )


@app.get("/healthz")
async def health() -> dict[str, str]:
    return {"status": "ok"}


@app.post("/v1/analyze", response_model=AnalysisResult)
async def analyze(
    file: Annotated[UploadFile, File()],
) -> AnalysisResult:
    contents = await file.read(MAX_UPLOAD_BYTES + 1)
    if not contents or len(contents) > MAX_UPLOAD_BYTES:
        raise HTTPException(status_code=413, detail="Document size is not supported")

    mime_type = detect_mime(contents)
    if mime_type not in SUPPORTED_TYPES:
        raise HTTPException(status_code=415, detail="Unsupported document format")

    async with analysis_slots:
        return await asyncio.to_thread(analyze_contents, contents, mime_type)