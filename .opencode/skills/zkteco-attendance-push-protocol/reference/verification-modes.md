# Verification Modes (Appendix 7)

Values for the `Verify` field on user information (`USERINFO.Verify`, Section 11.5 / 12.1.1.1) and
access groups (`AccGroup.Verify`, Section 12.1.1.14). `Verify` absent, null, or `-1` means "use
group verification mode" (0 if there is no access group).

| Verification | Description |
| --- | --- |
| 0 | Finger vein, face, fingerprint, card or password (automatic identification) |
| 1 | Only fingerprint |
| 2 | User ID verification |
| 3 | Only password |
| 4 | Only card |
| 5 | Fingerprint or password |
| 6 | Fingerprint or card |
| 7 | Card or password |
| 8 | User ID + fingerprint |
| 9 | Fingerprint + password |
| 10 | Card + fingerprint |
| 11 | Card + password |
| 12 | Fingerprint + password + card |
| 13 | User ID + fingerprint + password |
| 14 | User ID + fingerprint or Card + fingerprint |
| 15 | Face |
| 16 | Face + fingerprint |
| 17 | Face + password |
| 18 | Face + card |
| 19 | Face + fingerprint + card |
| 20 | Face + fingerprint + password |
| 21 | Finger vein |
| 22 | Finger vein + password |
| 23 | Finger vein + card |
| 24 | Finger vein + password + card |
| 25 | Palm print |
| 26 | Palm print + card |
| 27 | Palm print + face |
| 28 | Palm print + fingerprint |
| 29 | Palm print + fingerprint + face |
| 200 | Other |
