# คู่มือติดตั้ง PHP API + MariaDB บน Plesk

คู่มือนี้ใช้สำหรับย้ายระบบจาก Google Sheet / Apps Script ไปเป็น MariaDB บน Hostatom Plesk โดยให้หน้าเว็บเดิมเรียก `api/index.php`

## 1. สร้างฐานข้อมูลใน Plesk

1. เข้า Plesk > Databases > Add Database
2. ตั้งชื่อฐานข้อมูล เช่น `theproje_aisth`
3. ติ๊ก Create a database user
4. ตั้ง user เช่น `theproje_aisth`
5. กด Generate รหัสผ่าน และเก็บไว้ใส่ใน `api/config.php`
6. ถ้า PHP API อยู่บน Hostatom/Plesk เครื่องเดียวกัน ให้เลือก `Allow local connections only`
7. กด Create Database

ไม่ควรเลือก `Allow remote connections from any host` ยกเว้นจำเป็นจริง ๆ เพราะหน้าเว็บไม่ควรต่อ database โดยตรงอยู่แล้ว

## 2. Import ตาราง

เปิด phpMyAdmin ของ database นี้ แล้ว import ตามลำดับ:

1. `database/schema.sql`
2. ถ้าต้องการบัญชีทดสอบ ให้ import `database/seed-default-users.sql`

บัญชีทดสอบทั้งหมดใช้รหัส `1234`

## 3. ย้ายข้อมูลเดิมจาก Google Sheet

ถ้าต้องการย้ายข้อมูลจริง:

1. เปิด Google Sheet เดิม
2. Export แท็บ `Users` เป็น CSV
3. Export แท็บ `Data` เป็น CSV
4. รันคำสั่งบนเครื่องนี้:

```bash
php tools/google-sheets-csv-to-sql.php --users=/path/to/Users.csv --data=/path/to/Data.csv --out=/path/to/import-from-google.sql
```

5. นำไฟล์ `import-from-google.sql` ไป import ใน phpMyAdmin

หมายเหตุ: รหัสผ่านในชีตเดิมเป็น plain text แต่สคริปต์นี้จะแปลงเป็น `password_hash()` ให้ก่อนเข้า MariaDB

## 4. Upload PHP API

แนะนำให้สร้าง subdomain เช่น `api.aisth.pp.ua`

1. ใน Plesk สร้าง subdomain `api.aisth.pp.ua`
2. ตั้ง PHP version เป็น PHP 8.1 ขึ้นไป
3. เปิด SSL/TLS ด้วย Let's Encrypt
4. Upload ไฟล์ในโฟลเดอร์ `api/` ไปไว้ที่ document root ของ subdomain
5. Copy `api/config.sample.php` เป็น `api/config.php`
6. แก้ค่า database, password, allowed origins และ cleanup secret
7. ทดสอบ URL นี้ใน browser:

```text
https://api.aisth.pp.ua/index.php?action=health
```

ถ้าสำเร็จควรเห็น JSON ที่มี `"status":"ok"`

หลังทดสอบด้วยบัญชี `admin/user1/user2` แล้ว ให้เปลี่ยนรหัสผ่านทันที หรือไม่ต้อง import `database/seed-default-users.sql` ถ้าจะย้าย user จริงจาก Google Sheet

## 5. ตั้งค่าเว็บหน้า Vercel

ใน `index.html` ตั้งค่าเริ่มต้นไว้แล้ว:

```js
const DEFAULT_API_URL = 'https://theprojecthouseth.com/api/index.php';
```

ถ้าใช้โดเมน API อื่น ให้แก้บรรทัดนี้ก่อน push ตอนกลางคืน หรือเข้า modal ตั้งค่าระบบแล้วเปลี่ยน PHP API URL

## 6. ตั้งล้างข้อมูลเกิน 45 วัน

API จะดึงประวัติ active แค่ 45 วันตามค่า `active_history_days` ใน `api/config.php`

ถ้าต้องการ archive แล้วลบออกจากตาราง active ทุกวัน ให้ตั้ง Plesk Scheduled Task วันละครั้ง:

```bash
curl -fsS "https://api.aisth.pp.ua/index.php?action=cleanupExpiredRecords&secret=CHANGE_THIS_LONG_RANDOM_SECRET"
```

ระบบจะย้ายข้อมูลเก่าไป `records_archive` ก่อน แล้วจึงลบออกจาก `records` เพื่อให้หน้าเว็บเร็วขึ้นแต่ข้อมูลยังไม่หาย

## 7. แผน deploy กลางคืน

1. ทดสอบ `health` ให้ผ่าน
2. Import ข้อมูลเดิมให้ครบ
3. ทดสอบ login ด้วย user จริง 1 คน
4. ค่อย merge/push branch นี้ขึ้น GitHub ตอนเวลาที่ผู้ใช้น้อย
5. ถ้าเกิดปัญหา ใช้ Vercel rollback กลับ deployment ก่อนหน้าได้ทันที
