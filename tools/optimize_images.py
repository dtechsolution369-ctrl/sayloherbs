#!/usr/bin/env python3
"""
Reproducible WebP image optimization tool for Saylo Herbs India.

- Never modifies or deletes original images.
- Uses deterministic filename mapping (<relpath_stem>.webp, plus _800.webp for wide hero banners).
- Records original & optimized SHA-256 checksums, dimensions, alpha flag, and byte savings.
- Supports incremental runs (skips unchanged files whose output checksum matches manifest).
- Validates that all expected outputs exist, are non-empty, and match recorded checksums.

Usage:
  python tools/optimize_images.py --refs storage/data/image_refs.json
  python tools/optimize_images.py --validate-only
  python tools/optimize_images.py --all-in-input --dry-run
"""

from __future__ import annotations

import argparse
import hashlib
import json
import sys
from datetime import datetime, timezone
from pathlib import Path
from typing import Any

try:
    from PIL import Image, ImageOps, features
except ImportError as exc:
    sys.stderr.write(
        "ERROR: Pillow is required. Install via: pip install -r tools/requirements-images.txt\n"
    )
    raise SystemExit(2) from exc

IMAGE_EXTS = {".png", ".jpg", ".jpeg"}

# Role-based target profiles (max width/height and WebP quality)
ROLE_PROFILES: dict[str, dict[str, Any]] = {
    "hero_banner": {"max_dim": 1254, "quality": 84, "responsive_widths": [800]},
    "product_main": {"max_dim": 600, "quality": 85, "responsive_widths": []},
    "product_banner": {"max_dim": 1200, "quality": 82, "responsive_widths": []},
    "logo": {"max_dim": 160, "quality": 88, "responsive_widths": []},
    "other": {"max_dim": 1200, "quality": 82, "responsive_widths": []},
}


def sha256_file(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as fh:
        for chunk in iter(lambda: fh.read(65536), b""):
            h.update(chunk)
    return h.hexdigest()


def image_has_alpha(img: Image.Image) -> bool:
    if img.mode in ("RGBA", "LA"):
        alpha = img.getchannel("A")
        lo, _ = alpha.getextrema()
        return lo < 255
    if img.mode == "P" and "transparency" in img.info:
        rgba = img.convert("RGBA")
        lo, _ = rgba.getchannel("A").getextrema()
        return lo < 255
    return False


def resize_to_fit(img: Image.Image, max_dim: int) -> Image.Image:
    w, h = img.size
    if max(w, h) <= max_dim:
        return img
    scale = max_dim / float(max(w, h))
    new_size = (max(1, int(round(w * scale))), max(1, int(round(h * scale))))
    return img.resize(new_size, Image.Resampling.LANCZOS)


def deterministic_rel_stem(original_url: str) -> str:
    # /images/foo.png -> foo ; /images/sub/foo.jpg -> sub/foo ; /image/bar.jpg -> image/bar
    clean = original_url.replace("\\", "/").lstrip("/")
    if clean.startswith("images/"):
        clean = clean[len("images/") :]
    p = Path(clean)
    stem = str(p.with_suffix("")).replace("\\", "/")
    if ".." in stem.split("/") or stem.startswith("/"):
        raise ValueError(f"Unsafe path in original_url: {original_url}")
    return stem


def load_manifest(path: Path) -> dict[str, Any]:
    if not path.is_file():
        return {"items": []}
    return json.loads(path.read_text(encoding="utf-8"))


def save_webp(img: Image.Image, dest: Path, quality: int, keep_alpha: bool) -> None:
    dest.parent.mkdir(parents=True, exist_ok=True)
    target = img.convert("RGBA") if keep_alpha else img.convert("RGB")
    target.save(dest, format="WEBP", quality=quality, method=6)


def main() -> int:
    parser = argparse.ArgumentParser(description="Saylo Herbs India reproducible WebP optimizer")
    parser.add_argument("--project-root", default=str(Path(__file__).resolve().parent.parent))
    parser.add_argument("--input-dir", default="public/images")
    parser.add_argument("--output-dir", default="public/assets/images/optimized")
    parser.add_argument("--output-url-prefix", default="/assets/images/optimized")
    parser.add_argument("--manifest", default="storage/data/image_optimization_manifest.json")
    parser.add_argument("--refs", default="", help="JSON file from tools/export_image_refs.php")
    parser.add_argument("--all-in-input", action="store_true", help="Optimize every image in input-dir")
    parser.add_argument("--dry-run", action="store_true")
    parser.add_argument("--force", action="store_true", help="Rebuild even if SHA-256 matches manifest")
    parser.add_argument("--validate-only", action="store_true", help="Verify manifest & output files only")
    args = parser.parse_args()

    if not features.check("webp"):
        sys.stderr.write("ERROR: Installed Pillow build does not support WebP encoding.\n")
        return 2

    root = Path(args.project_root).resolve()
    input_dir = (root / args.input_dir).resolve()
    output_dir = (root / args.output_dir).resolve()
    manifest_path = (root / args.manifest).resolve()
    url_prefix = args.output_url_prefix.rstrip("/")

    existing_manifest = load_manifest(manifest_path)
    existing_by_url: dict[str, dict[str, Any]] = {
        str(item.get("original_url", "")): item for item in existing_manifest.get("items", [])
    }

    if args.validate_only:
        if not manifest_path.is_file():
            sys.stderr.write(f"ERROR: Manifest not found: {manifest_path}\n")
            return 1
        errors: list[str] = []
        checked = 0
        for item in existing_manifest.get("items", []):
            checked += 1
            orig_url = str(item.get("original_url", ""))
            orig_file = root / "public" / orig_url.lstrip("/")
            if not orig_file.is_file():
                errors.append(f"MISSING ORIGINAL: {orig_url}")
                continue
            if item.get("orig_sha256") and sha256_file(orig_file) != item["orig_sha256"]:
                errors.append(f"ORIGINAL CHANGED: {orig_url}")

            opt_url = str(item.get("optimized_url", ""))
            opt_file = root / "public" / opt_url.lstrip("/")
            if not opt_file.is_file() or opt_file.stat().st_size == 0:
                errors.append(f"MISSING OPTIMIZED: {opt_url}")
            elif item.get("opt_sha256") and sha256_file(opt_file) != item["opt_sha256"]:
                errors.append(f"OPTIMIZED CHECKSUM MISMATCH: {opt_url}")

            for rv in item.get("responsive", []):
                r_url = str(rv.get("url", ""))
                r_file = root / "public" / r_url.lstrip("/")
                if not r_file.is_file() or r_file.stat().st_size == 0:
                    errors.append(f"MISSING RESPONSIVE: {r_url}")
                elif rv.get("sha256") and sha256_file(r_file) != rv["sha256"]:
                    errors.append(f"RESPONSIVE CHECKSUM MISMATCH: {r_url}")

        print(json.dumps({"checked": checked, "errors": errors, "ok": len(errors) == 0}, indent=2))
        return 0 if not errors else 1

    # Gather targets
    targets: list[dict[str, Any]] = []
    if args.refs:
        refs_path = Path(args.refs)
        if not refs_path.is_absolute():
            refs_path = (root / refs_path).resolve()
        if not refs_path.is_file():
            sys.stderr.write(f"ERROR: Refs file not found: {refs_path}\n")
            return 1
        ref_data = json.loads(refs_path.read_text(encoding="utf-8"))
        for entry in ref_data.get("items", []):
            targets.append(
                {
                    "original_url": str(entry["url"]),
                    "role": str(entry.get("role", "other")),
                    "sources": list(entry.get("sources", [])),
                }
            )
    elif args.all_in_input:
        for p in sorted(input_dir.rglob("*")):
            if p.is_file() and p.suffix.lower() in IMAGE_EXTS:
                rel = p.relative_to(root / "public").as_posix()
                targets.append({"original_url": "/" + rel, "role": "other", "sources": ["scan"]})
    else:
        sys.stderr.write("ERROR: Provide --refs <file>, --all-in-input, or --validate-only.\n")
        return 1

    missing_originals: list[str] = []
    new_items: list[dict[str, Any]] = []
    built = 0
    skipped = 0
    total_orig = 0
    total_opt = 0

    for t in targets:
        orig_url = t["original_url"]
        role = t["role"] if t["role"] in ROLE_PROFILES else "other"
        profile = ROLE_PROFILES[role]
        orig_file = (root / "public" / orig_url.lstrip("/")).resolve()
        public_root = (root / "public").resolve()
        if not str(orig_file).startswith(str(public_root)) or not orig_file.is_file():
            missing_originals.append(orig_url)
            continue

        orig_sha = sha256_file(orig_file)
        orig_bytes = orig_file.stat().st_size
        stem = deterministic_rel_stem(orig_url)
        opt_rel = f"{stem}.webp"
        opt_file = (output_dir / opt_rel).resolve()
        opt_url = f"{url_prefix}/{opt_rel}"

        prev = existing_by_url.get(orig_url)
        can_reuse = (
            not args.force
            and prev is not None
            and prev.get("orig_sha256") == orig_sha
            and prev.get("role") == role
            and prev.get("profile") == profile
            and opt_file.is_file()
            and prev.get("opt_sha256") == sha256_file(opt_file)
            and all(
                (root / "public" / rv["url"].lstrip("/")).is_file()
                and rv.get("sha256") == sha256_file(root / "public" / rv["url"].lstrip("/"))
                for rv in prev.get("responsive", [])
            )
        )

        if can_reuse and prev is not None:
            prev_copy = dict(prev)
            prev_copy["sources"] = t["sources"]
            new_items.append(prev_copy)
            total_orig += int(prev_copy["orig_bytes"])
            total_opt += int(prev_copy["opt_bytes"])
            skipped += 1
            continue

        with Image.open(orig_file) as im_raw:
            im = ImageOps.exif_transpose(im_raw)
            orig_w, orig_h = im.size
            has_alpha = image_has_alpha(im)
            resized = resize_to_fit(im, int(profile["max_dim"]))
            opt_w, opt_h = resized.size

            responsive_entries: list[dict[str, Any]] = []
            if not args.dry_run:
                save_webp(resized, opt_file, int(profile["quality"]), has_alpha)
                opt_bytes = opt_file.stat().st_size
                opt_sha = sha256_file(opt_file)

                for rw in profile.get("responsive_widths", []):
                    if orig_w > rw:
                        rv_img = resize_to_fit(im, int(rw))
                        rv_rel = f"{stem}_{rw}.webp"
                        rv_file = (output_dir / rv_rel).resolve()
                        save_webp(rv_img, rv_file, int(profile["quality"]), has_alpha)
                        responsive_entries.append(
                            {
                                "url": f"{url_prefix}/{rv_rel}",
                                "width": rv_img.size[0],
                                "height": rv_img.size[1],
                                "bytes": rv_file.stat().st_size,
                                "sha256": sha256_file(rv_file),
                            }
                        )
            else:
                opt_bytes = 0
                opt_sha = ""

        saved_pct = round((1.0 - (opt_bytes / orig_bytes)) * 100.0, 1) if orig_bytes > 0 and not args.dry_run else 0.0
        new_items.append(
            {
                "original_url": orig_url,
                "optimized_url": opt_url,
                "role": role,
                "profile": profile,
                "sources": t["sources"],
                "has_alpha": has_alpha,
                "orig_width": orig_w,
                "orig_height": orig_h,
                "orig_bytes": orig_bytes,
                "orig_sha256": orig_sha,
                "opt_width": opt_w,
                "opt_height": opt_h,
                "opt_bytes": opt_bytes,
                "opt_sha256": opt_sha,
                "saved_pct": saved_pct,
                "responsive": responsive_entries,
            }
        )
        total_orig += orig_bytes
        total_opt += opt_bytes
        built += 1

    if missing_originals:
        sys.stderr.write(f"ERROR: Missing originals: {missing_originals}\n")
        return 1

    summary = {
        "count": len(new_items),
        "built": built,
        "skipped_unchanged": skipped,
        "total_orig_bytes": total_orig,
        "total_opt_bytes": total_opt,
        "total_saved_pct": round((1.0 - (total_opt / total_orig)) * 100.0, 1) if total_orig > 0 and not args.dry_run else 0.0,
    }

    manifest_doc = {
        "schema_version": 1,
        "generated_at": datetime.now(timezone.utc).isoformat(),
        "input_dir": args.input_dir,
        "output_dir": args.output_dir,
        "profiles": ROLE_PROFILES,
        "summary": summary,
        "items": new_items,
    }

    if not args.dry_run:
        manifest_path.parent.mkdir(parents=True, exist_ok=True)
        manifest_path.write_text(json.dumps(manifest_doc, indent=2) + "\n", encoding="utf-8")

    print(json.dumps({"dry_run": args.dry_run, "manifest": str(manifest_path), "summary": summary}, indent=2))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
