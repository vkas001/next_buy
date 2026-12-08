# 04 - Uploading Update Information (Section 9)

This function multiplexes the Download Command (`/iclock/getrequest`) request and adds an `INFO`
parameter in the URL. It mainly uploads the client's firmware version, counts of enrolled
users/fingerprints/attendance records, device IP, fingerprint/face algorithm versions, faces required
for enrollment, number of enrolled faces, and a mark of supported functions. Source pages 32-33.

## Client request

```
GET /iclock/getrequest?SN=${SerialNumber}&INFO=${Value1},${Value2},${Value3},${Value4},${Value5},${Value6},${Value7},${Value8},${Value9},${Value10}
Host: ${ServerIP}:${ServerPort}
```

| Item | Value |
| --- | --- |
| HTTP request method | `GET` |
| URI | `/iclock/getrequest` |
| HTTP protocol version | `1.1` |

## INFO fields

| Field | Required | Description |
| --- | --- | --- |
| `SN` | Required | Client's serial number. |
| `Value1` | - | Firmware version number. |
| `Value2` | - | Number of enrolled users. |
| `Value3` | - | Number of enrolled fingerprints. |
| `Value4` | - | Number of attendance records. |
| `Value5` | - | IP address of the equipment. |
| `Value6` | - | Version of fingerprint algorithm. |
| `Value7` | - | Version of face algorithm. |
| `Value8` | - | Number of faces required for face enrollment. |
| `Value9` | - | Number of enrolled faces. |
| `Value10` | - | Identifier of functions supported by the equipment: a string like `111` where each digit represents a function. `0` = not supporting, `1` = supporting. |
| Host header field | Required | - |
| Other header fields | Optional | - |

`Value10` function digits:

| Digit | Function |
| --- | --- |
| 1 | Fingerprint function |
| 2 | Face function |
| 3 | User photo function |
| 4 | Comparison photo function (when supported, parameter `BioPhotoFun` is set to 1) |
| 5 | Visible-light face template function (when supported, parameter `BioDataFun` is set to 1) |

Remarks: push the first 3 digits by default; push 5 digits when 5 are required. `VisilightFun` is
also set to 1.

For server responses, see *Download Command* (`07-get-commands.md`).

## Example

Client request:

```
GET /iclock/getrequest?SN=0316144680030&INFO=Ver%202.0.12-20150625,0,0,0,192.168.16.27,10,7,15,0,111 HTTP/1.1
Host: 58.250.50.81:8011
User-Agent: iClock Proxy/1.09
Connection: close
Accept: */*
```

Server response:

```
HTTP/1.1 200 OK
Server: nginx/1.6.0
Date: Tue, 30 Jun 2015 01:24:26 GMT
Content-Type: text/plain
Content-Length: 2
Connection: close
Pragma: no-cache
Cache-Control: no-store

OK
```
