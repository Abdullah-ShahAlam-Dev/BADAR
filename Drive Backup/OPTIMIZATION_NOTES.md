# Optimization Notes — Badar Energy PMS
(Yeh sirf notes hain, abhi koi file inhe implement nahi karti. Jab time ho, ek ek karke fix karna.)

---

## 1. unreadNotificationCount — poori collection load ho rahi hai (FIXED ✅)

STATUS: Apply ho chuka hai dono files mein:
    - app/Http/Controllers/AccountBaseController.php
    - app/Support/TopbarData.php

FILE: app/Http/Controllers/AccountBaseController.php (line ~86, method common())
FILE: app/Support/TopbarData.php (maine bhi abhi yehi purana tareeqa copy kiya hai)

PEHLE THA:
    $this->unreadNotificationCount = isset($this->user->unreadNotifications)
        ? count($this->user->unreadNotifications) : 0;

MASLA:
    `user()->unreadNotifications` ek Eloquent relationship hai. Jab isay
    property ki tarah access karte ho (`->unreadNotifications`), Laravel
    SAARI unread notifications rows DATABASE SE LOAD karta hai, phir
    PHP mein unhe count karta hai. Agar kisi user ki 500 unread
    notifications hain, 500 rows load hongi sirf ek number dikhane ke liye.

AB (FIXED):
    Method ki tarah call ki (bracket ke saath), taake SQL khud COUNT(*)
    chalaye, rows load na hon:
        $this->user->unreadNotifications()->count();

IMPACT: Har topbar wale page load par chalta hai (bohot frequent). Chhota
        fix, bada real-world impact — especially jin users ki notifications
        zyada hain unke liye.

---

## 2. CustomLinkSetting::all() — har request par (CONFIRMED)

FILE: app/Http/Controllers/AccountBaseController.php (method common())

ABHI:
    $this->customLink = CustomLinkSetting::all();

MASLA:
    Yeh setting shayad kam badalti hai (admin ke settings page se),
    lekin har single request par dobara DB se poori table load hoti hai.

BEHTAR (2 options, dono chhote hain):
    a) Laravel cache() helper se cache karo (e.g. Cache::remember('custom_links', 3600, fn() => CustomLinkSetting::all()))
    b) Ya company/global settings ke saath ek hi query mein combine karo

IMPACT: Medium — chhoti table hai, lekin har page load par extra round-trip.

---

## 3. sidebar_user_perms() aur add_*_permission() helpers — session caching already hai (GOOD, no change needed)

FILE: app/Helper/start.php

OBSERVATION: Yeh helpers (jaise add_project_permission()) already
    session()->has(...) check karte hain aur cache karte hain. Yeh sahi
    pattern hai. Koi action item nahi, sirf yeh note kar raha hoon ke
    maine confirm kar liya yeh already optimized hain.

---

## 4. Sidebar.vue — permissions missing (FUNCTIONALITY gap, performance nahi)

FILE: resources/views/sections/sidebar.vue

Yeh optimization nahi, access-control gap hai (already discuss ho chuka).
Yahan sirf reference ke liye likh raha hoon taake ek hi jagah sab notes mil jayein.
Har role ko sab links dikh rahe hain, original menu.blade.php ke v-if jaisa
permission check missing hai.

---

## 5. General suggestion — Laravel Debugbar / query count check

Jab bhi koi page (khaas taur par Advanced Dashboard, jisme 6 tabs hain —
Overview/Project/Dealer/HR/Ticket/Finance) load karo, Laravel Debugbar
install karke "Queries" tab dekho. 6-tab dashboard N+1 ka sabse zyada
common hotspot hota hai, kyunke har tab apna alag Model::with()... chalata
hai — agar `with()` relations missing hon to N+1 hoga.

STATUS: Abhi inspect nahi kiya, kyunke migration priority thi. Yeh agla
        step hona chahiye jab optimization phase shuru ho.
