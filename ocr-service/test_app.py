from fastapi.testclient import TestClient

import app as ocr_app


client = TestClient(ocr_app.app)


def test_health_endpoint_does_not_expose_configuration() -> None:
    response = client.get("/healthz")

    assert response.status_code == 200
    assert response.json() == {"status": "ok"}


def test_analyze_requires_a_long_bearer_token(monkeypatch) -> None:
    monkeypatch.setenv("IDENTITY_OCR_TOKEN", "x" * 40)

    response = client.post(
        "/v1/analyze",
        files={"file": ("document.jpg", b"\xff\xd8\xffpayload", "image/jpeg")},
    )

    assert response.status_code == 401


def test_analyze_rejects_a_wrong_token(monkeypatch) -> None:
    monkeypatch.setenv("IDENTITY_OCR_TOKEN", "x" * 40)

    response = client.post(
        "/v1/analyze",
        headers={"Authorization": f"Bearer {'y' * 40}"},
        files={"file": ("document.jpg", b"\xff\xd8\xffpayload", "image/jpeg")},
    )

    assert response.status_code == 401


def test_analyze_rejects_unsupported_file_content(monkeypatch) -> None:
    monkeypatch.setenv("IDENTITY_OCR_TOKEN", "x" * 40)

    response = client.post(
        "/v1/analyze",
        headers={"Authorization": f"Bearer {'x' * 40}"},
        files={"file": ("document.jpg", b"not an image", "image/jpeg")},
    )

    assert response.status_code == 415


def test_analyze_returns_bounded_ocr_result_without_decision_fields(monkeypatch) -> None:
    monkeypatch.setenv("IDENTITY_OCR_TOKEN", "x" * 40)
    monkeypatch.setattr(
        ocr_app,
        "analyze_contents",
        lambda contents, mime_type: ocr_app.AnalysisResult(
            text="Readable document text",
            page_count=1,
            mean_confidence=92.5,
            warnings=[],
        ),
    )

    response = client.post(
        "/v1/analyze",
        headers={"Authorization": f"Bearer {'x' * 40}"},
        files={"file": ("document.jpg", b"\xff\xd8\xffpayload", "image/jpeg")},
    )

    assert response.status_code == 200
    assert response.json() == {
        "text": "Readable document text",
        "page_count": 1,
        "mean_confidence": 92.5,
        "warnings": [],
    }
    assert "decision" not in response.json()