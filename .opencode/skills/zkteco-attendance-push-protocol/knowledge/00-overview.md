# 00 - Overview, Encoding, HTTP, Definitions, Process

Covers document Sections 1-4 (source pages 12-18).

## 1 Overview

The Push protocol is a data protocol defined on top of HTTP, established over a TCP/IP connection.
It is used for data interchange between a server and a ZKTeco attendance device or access-control
device. It defines:

- the transmission formats of data (user information, biometric templates, attendance records), and
- the command format for controlling devices.

Supported servers include WDMS, ZKECO, ZKNET, ZKBioSecurity 3.0, and third-party servers such as ESSL.

### 1.1 Features

- Active uploading of new data (the device pushes).
- Resuming transmission from a breakpoint (via timestamp markers).
- The client initiates all functions — uploading data or performing server-issued commands.

### 1.2 Encoding

Most data is ASCII, but some fields are encoded:

- **GB2312** for Chinese data.
- **UTF-8** for other languages.

Data involving this encoding:

- User names in a user information table.
- Content of short messages in a short message table.

### 1.3 Introduction to HTTP Protocol

The Push protocol is defined on HTTP. HTTP is a request/response protocol: a request is a method, a
URI and a protocol version, followed by a MIME-like message; a response is a status line followed by
a MIME-like message with server info, entity meta-information and an optional body.

Example client request:

```
GET /iclock/cdata/iclock/HTTP/1.1
User-Agent: Fiddler
Host: 113.108.97.187:8081
```

Example server response:

```
HTTP/1.1 200 OK
Server: nginx/0.8.12
Date: Fri, 10 Jul 2015 03:53:16 GMT
Content-Type: text/html; charset=utf-8
Transfer-Encoding: chunked
Connection: close
Content-Language: en
Expires: Fri, 10 Jul 2015 03:53:16 GMT
Vary: Cookie, Accept-Language
Last-Modified: Fri, 10 Jul 2015 03:53:16 GMT
ETag: "c487be9e924810a8c2e293dd7f5b0ab4"
Pragma: no-cache
Cache-Control: no-store
Set-Cookie: csrftoken=60fb55cedf203c197765688ca2d7bf9e; Max-Age=31449600; Path=/
Set-Cookie: sessionid=06d37fdc8f36490c701af2253af79f4a; Path=/
```

Remarks:

- HTTP communication usually occurs under a TCP/IP connection.
- The default port is TCP 80; other ports may be used.
- HTTP may also be implemented via other protocols.
- Only reliable transmission can be expected from HTTP; any protocol providing the same guarantee works.

## 2 Definitions (placeholder notation)

Format of a definition reference: `${ServerIP}`.

| Token | Meaning |
| --- | --- |
| `ServerIP` | The IP address of the server |
| `ServerPort` | A port of the server |
| `XXX` | An unknown value |
| `Value 1\Value 2\...\Value n` | Literal alternation of values |
| `Required` | Mandatory |
| `Optional` | Selectable |
| `SerialNumber` | Serial number: characters, numbers, or a combination |
| `NUL` | Null (`\0`) |
| `SP` | A space |
| `LF` | A line break (`\n`) |
| `HT` | A tab character (`\t`) |
| `DataRecord` | A data record |
| `CmdRecord` | A command record |
| `CmdID` | The ID of a command |
| `CmdDesc` | Command description |
| `Pin` | ID |
| `Time` | Attendance time |
| `Status` | Attendance status |
| `Verify` | Verification mode |
| `Workcode` | A workcode |
| `Reserved` | A reserved field |
| `OpType` | Operation type |
| `OpWho` | Operator |
| `OpTime` | Operation time |
| `BinaryData` | A binary data flow |
| `TableName` | The name of a data table |
| `SystemCmd` | A system command |
| `Key` | A key |
| `Value` | A value |
| `FilePath` | A file path |
| `URL` | A resource location |

## 3 Functions

Functions supported by the Push protocol, from the client's viewpoint:

- Initializing Information Exchange
- Uploading Update Information
- Uploading Data
- Downloading Command
- Command Reply
- Remote Attendance

### 3.1 Specification of Hybrid Identification Protocol

With many biometric types, per-type instructions become hard to integrate. The hybrid identification
protocol unifies the issue / upload / query / delete of biometric **templates** and **photos**.

Docking process:

1. The server issues two parameters to the device via Initialization Information Exchange:
   `MultiBioDataSupport`, `MultiBioPhotoSupport`.
2. The device uploads five parameters to the server via Pushing Configuration Information:
   `MultiBioDataSupport`, `MultiBioPhotoSupport`, `MultiBioVersion`, `MaxMultiBioDataCount`,
   `MaxMultiBioPhotoCount`.
3. Both sides compute the finally supported template/photo types from the intersection of the
   `MultiBioDataSupport` / `MultiBioPhotoSupport` values pushed by each other. Values are bit
   strings separated by colons, one position per biometric type (see `reference/biometric-types.md`).

Example:

| DEVICE Side | SERVER Side |
| --- | --- |
| MultiBioDataSupport=`0:1:0:0:0:0:0:0:0:1:0` | MultiBioDataSupport=`0:0:0:0:0:0:0:0:0:1:0` |
| MultiBioPhotoSupport=`0:0:0:0:0:0:0:0:0:1:0` | MultiBioPhotoSupport=`0:0:0:0:0:0:0:0:0:1:0` |

The device supports fingerprint templates, visible-light face templates and visible-light face
photos; the software supports face templates and visible-light face photos. Result: after docking,
only visible-light face templates and visible-light face photos are supported.

Unified upload/issue format once connected:

1. Server issues templates -> **Issue Unified Templates** interface.
2. Server issues photos -> **Issue Comparison Photos** interface.
3. Server queries template data -> **Query Unified Templates** interface.
4. Server queries template count -> **Query the Quantity of Unified Templates** interface.
5. Device uploads templates -> **Upload Unified Templates** interface.
6. Device uploads comparison photos -> **Upload Comparison Photos** interface.

Unified quantity interface:

1. Devices supporting hybrid identification push `MaxMultiBioDataCount`, `MaxMultiBioPhotoCount`
   at registration.
2. The device can upload the current counts in real time via Pushing Configuration Information.

Real-time upload of unified templates/photos:

1. Templates/photos registered on the device are uploaded to the server in real time (see
   *Upload Unified Templates* / *Upload Comparison Photos*).
2. `PostBackTmpFlag` controls whether the device returns unified templates when the software issues
   comparison photos (see *Issue Comparison Photos*).

Optimization strategy: the server can read `MultiBioVersion` from the device and, if it already
stores a template of that version, issue the template directly instead of a comparison photo
(extracting a photo into a template on-device is less efficient).

Special instruction: if a template with the same algorithm version and same biometric type is
issued for the same person, the device accepts both the issued template and the issued photo. Do not
issue both at once — it only adds device load.

## 4 Process

Between a client and a server that both use the Push protocol, **Initialization Information Exchange
must be initiated successfully by the client first**; only then can other functions be used (uploading
data, obtaining server commands, uploading update information, replying to commands). These
functions are not necessarily in order but depend on the client application's development.

## Endpoint summary

| Purpose | Method | URI |
| --- | --- | --- |
| Initialization exchange | GET | `/iclock/cdata?SN=..&options=all` |
| Public key / factor exchange | POST | `/iclock/exchange?SN=..&type=publickey|factors` |
| Push configuration | POST | `/iclock/cdata?SN=..&table=options` |
| Upload update info / get command | GET | `/iclock/getrequest?SN=..` |
| Heartbeat | GET | `/iclock/ping?SN=..` |
| Upload data | POST | `/iclock/cdata?SN=..&table=<TABLE>` |
| Upload attendance photo (alt) | POST | `/iclock/fdata` |
| Download upgrade file | GET | `/iclock/file?SN=..&url=..` |
| Command reply | POST | `/iclock/devicecmd?SN=..` |
| Remote attendance (fetch user) | GET | `/iclock/cdata?SN=..&table=RemoteAtt&PIN=..` |
| Background verification data | POST | `/iclock/cdata?SN=..&type=PostVerifyData` |
