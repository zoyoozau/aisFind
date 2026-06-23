# Project Setup Notes

อ่านไฟล์นี้ก่อนเริ่มทำงานหรือเริ่มแชทใหม่ เพื่อจำภาพรวมว่าโดเมน เว็บ API และฐานข้อมูลอยู่ที่ไหน

## สรุปภาพรวม

ระบบนี้แยกเป็น 3 ส่วน:

1. โดเมนหลัก `aisth.pp.ua` จดไว้ที่ NIC.UA
2. ไฟล์เว็บหลักอยู่บน GitHub Pages
3. PHP API และ MariaDB อยู่บน Hostatom/Plesk

## 1. Domain / DNS

โดเมน:

```text
aisth.pp.ua
```

ผู้ให้บริการที่จดโดเมน:

```text
NIC.UA
https://nic.ua
```

Nameserver ปัจจุบัน:

```text
ns10.uadns.com
ns11.uadns.com
ns12.uadns.com
```

งานที่เกี่ยวกับ DNS เช่นเพิ่ม `test.aisth.pp.ua` ต้องเข้า NIC.UA / UADNS ไม่ใช่ GitHub, Vercel หรือ Plesk

ค่า DNS ปัจจุบันที่เคยตรวจพบ:

```text
aisth.pp.ua      -> GitHub Pages IP
www.aisth.pp.ua  -> zoyoozau.github.io
```

ถ้าจะสร้าง subdomain สำหรับทดสอบ:

```text
Type: A
Host/Name: test
Value/IP: 27.254.143.11
TTL: default
```

หลังตั้ง DNS แล้วต้องไปเพิ่ม domain/subdomain `test.aisth.pp.ua` ใน Plesk ด้วย และเปิด SSL ให้เรียบร้อย

## 2. Website Frontend

ไฟล์เว็บหลักอยู่ที่ GitHub:

```text
https://github.com/zoyoozau/aisFind
```

หน้าเว็บถูกเผยแพร่ด้วย GitHub Pages:

```text
https://aisth.pp.ua/
```

GitHub Pages settings:

```text
Repository: zoyoozau/aisFind
Settings > Pages
Source: Deploy from a branch
Branch: main
Folder: / (root)
Custom domain: aisth.pp.ua
```

ไฟล์ `CNAME` ใน repo มีค่า:

```text
aisth.pp.ua
```

ข้อควรระวัง:

- Push หรือ merge เข้า `main` จะอัปเดตเว็บจริงบน GitHub Pages
- Branch ทดสอบตอนนี้ใช้ชื่อ `tested`
- GitHub Pages ปกติไม่ได้ทำ preview แยก branch แบบ Vercel โดยอัตโนมัติ

## 3. PHP API

PHP API อยู่บน Hostatom/Plesk ภายใต้โดเมน:

```text
theprojecthouseth.com
```

ตำแหน่งไฟล์ API บน Plesk:

```text
Home directory / httpdocs / api /
```

ไฟล์สำคัญใน API:

```text
httpdocs/api/index.php
httpdocs/api/config.php
httpdocs/api/.htaccess
```

URL API ปัจจุบัน:

```text
https://theprojecthouseth.com/api/index.php
```

Health check:

```text
https://theprojecthouseth.com/api/index.php?action=health
```

ผลที่ควรได้ถ้าระบบเชื่อมต่อได้:

```json
{"status":"ok","message":"เชื่อมต่อ PHP API และ MariaDB สำเร็จ","activeHistoryDays":45}
```

ข้อควรระวัง:

- ห้าม commit `config.php` ที่มีรหัสฐานข้อมูลขึ้น GitHub
- ให้เก็บรหัสฐานข้อมูลไว้เฉพาะบน Plesk ใน `httpdocs/api/config.php`
- `.htaccess` ต้องอยู่ใน `httpdocs/api/` เพื่อกันคนเปิดดู `config.php` ผ่าน browser

## 4. Database

ฐานข้อมูลอยู่บน Hostatom/Plesk:

```text
Plesk > Databases
MariaDB
```

การเชื่อมต่อจาก PHP API ควรเป็น:

```php
'host' => 'localhost',
'port' => 3306,
```

ใน Plesk ให้เลือก:

```text
Allow local connections only
```

เหตุผล:

- PHP API และ MariaDB อยู่บน Hostatom/Plesk เครื่องเดียวกัน
- เว็บ frontend ไม่ควรต่อ database โดยตรง
- ผู้ใช้เข้าเว็บ -> เว็บเรียก PHP API -> PHP API ต่อ MariaDB ด้วย localhost
- ปลอดภัยกว่าการเปิด remote database ให้ทุก host

## 5. Current API URL In Frontend

ใน `index.html` ค่า default ควรชี้มาที่ API ของ Hostatom:

```js
const DEFAULT_API_URL = 'https://theprojecthouseth.com/api/index.php';
```

ถ้า browser ของผู้ใช้เคยจำ URL เก่าของ Google Apps Script ไว้ ระบบมี logic ย้ายค่าเก่า `script.google.com` ให้กลับมาใช้ default API ใหม่

## 6. Branches

Production:

```text
main
```

Testing / migration branch:

```text
tested
```

แนวทางทำงาน:

1. ทำและทดสอบงานใหม่บน `tested`
2. ทดสอบ API ที่ Hostatom/Plesk ให้ผ่าน
3. ทดสอบ login / add data / get history / delete data
4. ค่อย merge หรือ push เข้า `main` ตอนพร้อมอัปเดตเว็บจริง

## 7. Important Files In This Repo

PHP API:

```text
api/index.php
api/config.sample.php
api/.htaccess
```

Database:

```text
database/schema.sql
database/seed-default-users.sql
```

Migration tool:

```text
tools/google-sheets-csv-to-sql.php
```

Plesk setup guide:

```text
PLESK-MARIADB-SETUP.md
```

Project map:

```text
PROJECT-SETUP-NOTES.md
```

## 8. Do Not Forget

- NIC.UA = จัดการโดเมนและ DNS ของ `aisth.pp.ua`
- GitHub Pages = เก็บและเผยแพร่ไฟล์เว็บ `aisth.pp.ua`
- Hostatom/Plesk = เก็บ PHP API และ MariaDB
- ห้ามใส่รหัส database ใน GitHub
- ก่อนแก้ production ให้เช็ก branch ว่าอยู่ `tested` หรือ `main`
