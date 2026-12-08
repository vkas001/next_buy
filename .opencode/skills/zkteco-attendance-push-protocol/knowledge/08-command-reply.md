# 08 - Command Reply (Section 13)

After getting a command issued by the server, the client must reply with the corresponding command
result. Source pages 141-143.

## Client request

```
POST /iclock/devicecmd?SN=${SerialNumber}
Host: ${ServerIP}:${ServerPort}
Content-Length: ${XXX}

${CmdRecord}
```

| Item | Value |
| --- | --- |
| HTTP request method | `POST` (source annotation says GET method; the wire form shown is POST) |
| URI | `/iclock/devicecmd` |
| HTTP protocol version | `1.1` |

## Reply record

The response entity is one or more command reply records, joined by `${LF}`. Each reply contains
`ID`, `Return` and `CMD`:

| Field | Meaning |
| --- | --- |
| `ID` | Number of the command issued by the client (must echo the server's `${CmdID}`). |
| `Return` | Returned result after the client executes the command (see Appendix 1). |
| `CMD` | Description of the command issued by the server (`DATA`, `CLEAR_LOG`, `REBOOT`, ...). |

A small number of replies contain extra information; see each command's definition for the exact
format.

## Server response

```
HTTP/1.1 200 OK
Date: ${XXX}
Content-Length: 2
...

OK
```

## Example

Client request:

```
POST /iclock/devicecmd?SN=0316144680030 HTTP/1.1
Host: 58.250.50.81:8011
User-Agent: iClock Proxy/1.09
Connection: close
Accept: */*
Content-Length: 143

ID=info8487&Return=0&CMD=DATA
ID=info8488&Return=0&CMD=DATA
ID=info8489&Return=0&CMD=DATA
ID=info7464&Return=0&CMD=DATA
ID=fp7464&Return=0&CMD=DATA
```

Server response:

```
HTTP/1.1 200 OK
Server: nginx/1.6.0
Date: Tue, 30 Jun 2015 01:24:48 GMT
Content-Type: text/plain
Content-Length: 2
Connection: close
Pragma: no-cache
Cache-Control: no-store

OK
```
