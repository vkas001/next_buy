# 02 - Communication Encryption (Sections 6-7 + Appendix 8)

Only used when communication encryption is supported. Requires protocol version 2.4.0+ (see
Appendix 6). Source pages 26-27 and 155-158.

## 6 Exchange of Public Keys

The device pushes its public key and receives the server's public key.

### Client request

```
POST /iclock/exchange?SN=${SerialNumber}&type=publickey
Host: ${ServerIP}:${ServerPort}
Content-Length: ${XXX}
PublicKey: ${XXX}
```

| Item | Value |
| --- | --- |
| HTTP request method | `POST` |
| URI | `/iclock/exchange` |
| HTTP protocol version | `1.1` |
| Host header field | Required |
| Other header fields | Optional |
| `PublicKey` | The device public key returned by the encryption library. |

### Server response

```
HTTP/1.1 200 OK
Server: ${XXX}
Set-Cookie: ${XXX}; Path=/; HttpOnly
Content-Type: application/push;charset=UTF-8
Content-Length: ${XXX}
Date: ${XXX}

PublicKey=${XXX}
```

`PublicKey` is the server public key returned by the server.

## 7 Exchange Factor

The device pushes its factor and receives the server factor.

### Client request

```
POST /iclock/exchange?SN=${SerialNumber}&type=factors
Host: ${ServerIP}:${ServerPort}
Content-Length: ${XXX}
Factors: ${XXX}
```

| Item | Value |
| --- | --- |
| HTTP request method | `POST` |
| URI | `/iclock/exchange` |
| HTTP protocol version | `1.1` |
| Host header field | Required |
| Other header fields | Optional |
| `Factors` | The device factor returned by the encryption library. |

### Server response

```
HTTP/1.1 200 OK
Server: ${XXX}
Set-Cookie: ${XXX}; Path=/; HttpOnly
Content-Type: application/push;charset=UTF-8
Content-Length: ${XXX}
Date: ${XXX}

Factors=${XXX}
```

`Factors` is the server factor returned by the server.

## Appendix 8 - Data encryption key exchange scheme

- **Algorithm:** the encryption algorithm library is packaged uniformly; the device uses the static
  library.

### Scheme

a) The asymmetric public/private key is initialized when device and server reconnect.

b) Device and server exchange public keys:

- The device sends the device public key **P1** to the server.
- The server returns the server public key **P2** to the device.
- Both now hold public keys P1 and P2.

c) Device and server exchange factors:

- The device generates factor **R1** and sends it to the server encrypted with the server's public key.
- The server uses its private key to recover the device factor R1.
- The server generates factor **R2** and sends it to the device encrypted with the device's public key.
- The device uses its private key to recover the server factor R2.
- Both now hold factors R1 and R2.

d) With R1 and R2, both sides run the same obfuscation algorithm to derive a **session key**
   (`sessionKey`), used as the symmetric key for all subsequent data transfer.

### Compatibility scheme

Compatibility is decided by the protocol versions of device and server.

**Annotation:**

a) The device decides HTTPS vs HTTP from the configured server address.

b) The first request header adds `pushver` (device's current communication protocol version); the
   software's reply adds `PushProtVer` (the protocol version the software was developed against).
   Device and server take the **lowest** protocol version and communicate on it.

c) Case 1: when neither side's protocol versions are supported, plain (explicit) transmission is used.

d) Case 2: when a protocol version supporting data encryption is set and both sides support it, the
   data encryption scheme is used.

e) Order of interaction:

- New protocol exchanges public keys P1, P2.
- New protocol exchanges factors R1, R2.
- Crc32 verification is carried out for the signature of communication data. Both sides hold R1 and
  R2, then run the same obfuscation algorithm to generate `sessionKey`.

See the source figures `figure-06-p157.png` and `figure-07-p157.png` for the Case 1 / Case 2 flows.
