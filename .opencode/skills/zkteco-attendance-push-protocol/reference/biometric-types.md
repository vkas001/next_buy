# Biometric Type Index Definition (Appendix 10)

`Type` values used in unified-template and comparison-photo records (`BIODATA`, `BIOPHOTO`),
`MultiBio*` support bit strings, and the per-type "individual number" (`No`) semantics.

## Type index

| Index | Type | Band |
| --- | --- | --- |
| 0 | Common | - |
| 1 | Fingerprint | Near-infrared |
| 2 | Near-infrared face | Near-infrared |
| 3 | Voiceprint | Near-infrared |
| 4 | Iris | Near-infrared |
| 5 | Retina | Near-infrared |
| 6 | Palmprint | Near-infrared |
| 7 | Finger vein | Near-infrared |
| 8 | Palm vein | Near-infrared |
| 9 | Visible light face | Visible light |
| 10 | Visible light palm | Visible light |

Types 1-8 belong to near-infrared; types 9-10 belong to visible light.

## `No` (biometric individual number) semantics

- **Fingerprint:** `0`-`9` = little finger / ring finger / middle finger / index finger / thumb of the
  left hand, then thumb / index finger / middle finger / ring finger / little finger of the right hand.
- **Finger vein:** same as fingerprints.
- **Face:** all `0`.
- **Iris:** `0` = left eye, `1` = right eye.
- **Palm / visible light palm:** `0` = left hand, `1` = right hand.

## `MultiBio*` capability parameters

All use the bit-string form separated by colons, one position per biometric type index.

| Parameter | Description |
| --- | --- |
| `MultiBioPhotoSupport` | `0` not supported / `1` supported. E.g. `0:1:1:0:0:0:0:0:0:0:0` = near-infrared fingerprint photo and face photo supported. |
| `MultiBioDataSupport` | `0` not supported / `1` supported. E.g. `0:1:1:0:0:0:0:0:0:0:0` = near-infrared fingerprint template and face template supported. |
| `MultiBioVersion` | `0` not supported; non-`0` = supported algorithm version number. E.g. `0:10:0:7:0:0:0:0:0:0:0:0` = fingerprint algorithm 10.0 and near-infrared face algorithm 7.0. |
| `MaxMultiBioDataCount` | `0` not supported; non-`0` = supported maximum template capacity. E.g. `0:10000:3000:0:...` = max 10000 fingerprint templates and 3000 near-infrared face templates. |
| `MaxMultiBioPhotoCount` | `0` not supported; non-`0` = supported maximum photo capacity. E.g. `0:10000:3000:0:...` = max 10000 fingerprint photos and 3000 near-infrared face photos. |
| `MultiBioDataCount` | Current number of bio-templates. E.g. `0:10000:3000:0:...`. |
| `MultiBioPhotoCount` | Current number of biometric photos. E.g. `0:10000:3000:0:...`. |

## Contrast: comparison-photo `Type` value set

The `BIOPHOTO` / `BIODATA` `Type` field uses the same index set, spelled out in the source as:
`0` common, `1` fingerprint, `2` face (near-infrared), `3` vocal print, `4` iris, `5` retina,
`6` palm print, `7` finger vein, `8` palm, `9` visible light face, `10` visible light palm.

## Related reference

- `MultiBio*` parameters at handshake: `../knowledge/01-initialization.md`.
- `MultiBio*` parameters pushed by the device: `../knowledge/03-push-config.md`.
- Unified template record fields: `../knowledge/06-uploading-data.md` (11.12), `12.1.1.6`.
- Comparison photo record fields: `../knowledge/06-uploading-data.md` (11.15), `12.1.1.8`.
