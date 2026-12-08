# 09 - Remote Attendance (Section 14)

When a user on a business trip needs to check in but no information about the user is stored on the
attendance machine, the user can check in remotely. Source pages 144-145.

## Application scenario

The user enters their ID on the attendance machine keypad and presses OK. The machine requests all
information about that user (basic information and fingerprint information) from the server. The
user then checks in. After being downloaded, the user information is stored on the machine for a
period of time (set via a parameter), after which it is deleted.

## Client request

```
GET /iclock/cdata?SN=${SerialNumber}&table=RemoteAtt&PIN=${XXX} HTTP/1.1
Host: ${ServerIP}:${ServerPort}
```

| Item | Value |
| --- | --- |
| HTTP request method | `GET` |
| URI | `/iclock/cdata` |
| HTTP protocol version | `1.1` |
| `table=RemoteAtt` | Acquiring user information for remote attendance. |
| `PIN=${XXX}` | ID information to be required. |
| Host header field | Required |
| Other header fields | Optional |

## Server response

When user information exists:

```
HTTP/1.1 200 OK
Date: ${XXX}
Content-Length: ${XXX}
...

DATA${SP}UPDATE${SP}USERINFO${SP}PIN=${XXX}${HT}Name=${XXX}${HT}Passwd=${XXX}${HT}Card=${XXX}${HT}Grp=${XXX}${HT}TZ=${XXX}${HT}Pri=${XXX}
DATA${SP}UPDATE${SP}FINGERTMP${SP}PIN=${XXX}${HT}FID=${XXX}${HT}Size=${XXX}${HT}Valid=${XXX}${HT}TMP=${XXX}
OK
```

`${LF}` separates multiple data records of the response entity. For specific data formats, see
*Issuing User Information* (`12.1.1.1`) and *Issuing Fingerprint Template* (`12.1.1.3`).
