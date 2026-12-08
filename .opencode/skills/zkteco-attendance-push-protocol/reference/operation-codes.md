# Operation Codes (Appendix 3-5)

`${OpType}` values used in uploaded operation records (`OPLOG`, Section 11.4), the operands each
code carries (Appendix 4), and alarm reasons (Appendix 5).

## Appendix 3 - Operation codes

| Code | Meaning |
| --- | --- |
| 0 | Startup |
| 1 | Shutdown |
| 2 | Authentication fails |
| 3 | Alarm |
| 4 | Access menu |
| 5 | Change settings |
| 6 | Enroll fingerprint |
| 7 | Enroll password |
| 8 | Enroll HID card |
| 9 | Delete user |
| 10 | Delete fingerprint |
| 11 | Delete password |
| 12 | Delete RF card |
| 13 | Clear data |
| 14 | Create MF card |
| 15 | Enroll MF card |
| 16 | Register MF card |
| 17 | Delete MF card registration |
| 18 | Clear MF card content |
| 19 | Move enrolled data into the card |
| 20 | Copy data in the card to the machine |
| 21 | Set time |
| 22 | Delivery configuration |
| 23 | Delete entry and exit records |
| 24 | Clear administrator privilege |
| 25 | Modify access group settings |
| 26 | Modify user access settings |
| 27 | Modify access time period |
| 28 | Modify unlocking combination settings |
| 29 | Unlock |
| 30 | Enroll a new user |
| 31 | Change fingerprint attribute |
| 32 | Duress alarm |
| 33 | Doorbell call |
| 34 | Anti-passback |
| 35 | Delete attendance photo |
| 36 | Modify other user information |
| 37 | Holidays |
| 38 | Restore data |
| 39 | Backup data |
| 40 | U-disk upload |
| 41 | U-disk download |
| 42 | U-disk attendance record encryption |
| 43 | Delete records after successful download |
| 53 | Exit button |
| 54 | Door sensor |
| 55 | Alarm |
| 56 | Recovery parameters |
| 68 | Register user photo |
| 69 | Edit user photo |
| 70 | Modify user name |
| 71 | Modify user permissions |
| 76 | Modify network settings IP |
| 77 | Modify network settings mask |
| 78 | Modify network settings gateway |
| 79 | Modify network settings DNS |
| 80 | Modify connection settings password |
| 81 | Modify connection settings device ID |
| 82 | Modify cloud server address |
| 83 | Modify cloud server port |
| 87 | Modify access control record settings |
| 88 | Modify face parameter icon |
| 89 | Modify fingerprint parameter icon |
| 90 | Modify finger vein parameter icon |
| 91 | Modify palmprint parameter icon |
| 92 | U-disk upgrade icon |
| 100 | Modify RF card information |
| 101 | Enroll face |
| 102 | Modify personnel permissions |
| 103 | Delete personnel permissions |
| 104 | Add personnel permissions |
| 105 | Delete access control records |
| 106 | Delete face |
| 107 | Delete personnel photo |
| 108 | Modify parameters |
| 109 | Select WIFISSID |
| 110 | proxy enable |
| 111 | proxyip modification |
| 112 | Proxy port modification |
| 113 | Change personnel password |
| 114 | Modify face information |
| 115 | Change operator's password |
| 116 | Restore access control settings |
| 117 | The operator password is entered incorrectly |
| 118 | operator password lock |
| 120 | Modify the data length of the Legic card |
| 121 | Register finger vein |
| 122 | Modify finger vein |
| 123 | Delete finger vein |
| 124 | Register palmprint |
| 125 | Modify palmprint |
| 126 | Delete palmprint |

## Appendix 4 - Operation objects

`${Value1}`-`${Value4}` in `OPLOG <OpType> <OpWho> <OpTime> <Value1> <Value2> <Value3> <Reserved>`.

| Operation code | Operation object 1 | Operation object 2 | Operation object 3 | Operation object 4 |
| --- | --- | --- | --- | --- |
| 2 | If 1:1 authentication is used, this is user ID. | | | |
| 3 | Alarm (for alarm causes, see Appendix 5) | | | |
| 5 | Sequence number of modified setting item | Value after modification | | |
| 6 | User ID | Sequence number of the fingerprint | Length of the fingerprint template | |
| 9 | User ID | | | |
| 10 | User ID | | | |
| 11 | User ID | | | |
| 12 | User ID | | | |

## Appendix 5 - Alarm reasons

Used as the operation object for operation code 3 (Alarm).

| Alarm reason | Meaning |
| --- | --- |
| 50 | Door Close Detected |
| 51 | Door Open Detected |
| 53 | Out Door Button |
| 54 | Door Broken Accidentally |
| 55 | Machine Been Broken |
| 58 | Try Invalid Verification |
| 65535 | Alarm Cancelled |
