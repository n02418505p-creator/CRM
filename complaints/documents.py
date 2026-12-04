"""Account-application documents.

The files clients upload on the website's Trading page are kept in a private
folder on the website server. Staff open them through the CRM, which fetches
each file from website/public_html/complaints-file.php with the shared API key.
"""
import json
import mimetypes
import urllib.error
import urllib.request

from django.conf import settings

MAX_BYTES = 40 * 1024 * 1024
# Shown in the browser; everything else is downloaded.
INLINE_TYPES = {"application/pdf", "image/png", "image/jpeg", "image/gif", "image/webp"}

# Account types and exchanges offered on the website's application form.
ACCOUNT_TYPES = [
    "Individual", "Joint", "Corporate / Institution", "Trust / Partnership",
    "Society / Church / Club", "Pension Fund", "Other",
]
EXCHANGES = ["ZSE", "VFEX", "ZSE & VFEX"]


class DocumentUnavailable(Exception):
    pass


def content_type_for(name):
    guessed, _ = mimetypes.guess_type(name or "")
    return guessed or "application/octet-stream"


def fetch(reference, stored):
    """Return the file's bytes, or raise DocumentUnavailable."""
    if not stored:
        raise DocumentUnavailable("This document was not stored when the application was sent.")
    request = urllib.request.Request(
        settings.DOCUMENTS_URL,
        data=json.dumps({"reference": reference, "file": stored}).encode("utf-8"),
        headers={
            "Content-Type": "application/json",
            "X-API-Key": settings.COMPLAINTS_API_KEY,
            "User-Agent": "MMC-Complaints-Portal/1.0",
        },
        method="POST",
    )
    try:
        with urllib.request.urlopen(request, timeout=30) as response:
            content = response.read(MAX_BYTES + 1)
    except urllib.error.HTTPError as exc:
        if exc.code == 404:
            raise DocumentUnavailable("The file could not be found on the website server.") from exc
        raise DocumentUnavailable("The website server refused the request for this file.") from exc
    except Exception as exc:  # network problems, timeouts
        raise DocumentUnavailable("The website server could not be reached. Please try again.") from exc
    if len(content) > MAX_BYTES:
        raise DocumentUnavailable("This file is too large to open here.")
    return content


def delete_all(reference):
    """Ask the website server to delete an application's stored documents. Returns True on success."""
    request = urllib.request.Request(
        settings.DOCUMENTS_URL,
        data=json.dumps({"reference": reference, "action": "delete"}).encode("utf-8"),
        headers={
            "Content-Type": "application/json",
            "X-API-Key": settings.COMPLAINTS_API_KEY,
            "User-Agent": "MMC-Complaints-Portal/1.0",
        },
        method="POST",
    )
    try:
        with urllib.request.urlopen(request, timeout=20) as response:
            return json.loads(response.read(10000) or b"{}").get("ok") is True
    except Exception:
        return False
