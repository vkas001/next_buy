# 05 - Heartbeat (Section 10)

Used to maintain a heartbeat with the server. When processing a big data upload, use `ping` to keep
the heartbeat; when big data processing is done, use the get request to keep the heartbeat. Source
pages 34-35.

## Client request

```
GET /iclock/ping?SN=${SerialNumber} HTTP/1.1
Cookie: token=${XXX}
Host: ${ServerIP}:${ServerPort}
Content-Length: ${XXX}
```

| Item | Value |
| --- | --- |
| HTTP request method | `POST` (source annotation says POST; the wire form shown is `GET`) |
| URI | `/iclock/ping` |
| HTTP protocol version | `1.1` |

## Server response

```
HTTP/1.1 200 OK
Server: Apache-Coyote/1.1
Content-Length: ${XXX}
Date: ${XXX}

OK
```

## Example

Client request:

```
GET /iclock/ping?SN=3383154200002 HTTP/1.1
Cookie: token=cb386eb5f8219329db63356fb262ddff
Host: 192.168.213.17:8088
User-Agent: iClock Proxy/1.09
Connection: starting
Accept: application/push
Accept-Charset: UTF-8
Accept-Language: zh-CN
Content-Type: application/push;charset=UTF-8
Content-Language: zh-CN
```

Server response:

```
HTTP/1.1 200 OK
Server: Apache-Coyote/1.1
Content-Length: 2
Date: Tue, 10 Jan 2017 07:42:41 GMT

OK
```
