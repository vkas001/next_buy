# Error Codes (Appendix 1 + Appendix 9)

`Return` values in command replies and error codes in error logs. Sources: Appendix 1 and Appendix 9.

## General / command reply codes (Appendix 1)

| Error code | Description |
| --- | --- |
| 0 | Successful |
| -1 | The parameter is incorrect. |
| -2 | The transmitted user photo data does not match the given size. |
| -3 | Reading or writing is incorrect. |
| -9 | The transmitted template data does not match the given size. |
| -10 | The fingerprint template format is illegal. |
| -11 | The user specified by PIN does not exist in the equipment. |
| -12 | The fingerprint template is illegal. |
| -30 | Limited capacity. |
| -1001 | The integrated template algorithm's version is inconsistent. |
| -1002 | Not supported by the equipment. |
| -1003 | Command execution timeout. |
| -1004 | The equipment is busy. |
| -1005 | The data is too long. |
| -1006 | The data and equipment configuration are inconsistent. |
| -1007 | Memory error. |
| -1008 | Failed to get server data. |

## ENROLL_FP / ENROLL_BIO codes (Appendix 1)

| Error code | Description |
| --- | --- |
| 2 | Enroll Fingerprint: fingerprints of the user already exist. |
| 4 | Enroll Fingerprint: registration fails, usually caused by inferior fingerprint quality or inconsistency of the three fingerprints. |
| 5 | Enroll Fingerprint: registered fingerprints already exist in the fingerprint database. |
| 6 | Enroll Fingerprint: registration is cancelled. |
| 7 | Enroll Fingerprint: registration cannot proceed because the device is busy. |

## PutFile `Action=SyncData` codes (Appendix 1)

| Error code | Description |
| --- | --- |
| n > 0 | Data is synchronized, with `n` commands successfully processed. |

## ENROLL_MF `RETRY` result values (Section 12.6.2)

| Value | Description |
| --- | --- |
| 0 | Command executed successfully |
| -1 | Parameter error |
| -3 | Access error |
| 4 | Register failed retries |
| 5 | Log out over time |
| 6 | Click Esc to exit the registration screen |

## Error-log codes (Appendix 9)

Used by `ERRORLOG.ErrCode` on upload (Section 11.16).

| Error code | Description |
| --- | --- |
| `00000000` | Succeed |
| `D01E0001` | Face detection failed |
| `D01E0002` | Face occlusion |
| `D01E0003` | Lack of clarity |
| `D01E0004` | Face angle is too big |
| `D01E0005` | Live detection failed |
| `D01E0006` | Extraction template failed |

### Error code generation rules

Format: **generator + module + type + error value**.

| Part | Position | Values |
| --- | --- | --- |
| Generator | 1st char | `D` device-side error, `S` software-side error |
| Module (device) | 2nd-3rd chars | `01` PUSH communication, `02` template processing, `03` hardware interaction, `04` PULL communication, `05` offline communication, `06` data transfer, `07` licensing service |
| Module (software) | 2nd-3rd chars | Undetermined |
| Type | 4th char | `E` = ERROR |
| Error value | 5th-8th chars | integer data |

Example: `D01E0001` = Device / PUSH communication (01) / Error (E) / value 0001.
