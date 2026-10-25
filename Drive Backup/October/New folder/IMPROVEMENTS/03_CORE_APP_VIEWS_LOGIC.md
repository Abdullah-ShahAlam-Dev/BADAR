# 🏛️ 03: Core Application (`resources/views`) Views Logic Audit

> **Total Findings:** 848  
> **High Severity (DB Queries in Views):** 93  
> **Medium Severity (Math, Transforms, Permissions):** 722  
> **Low Severity (Relation Counts):** 33  
> **Status:** Pending Architectural Cleanup

---

## 🔍 1. Pattern-Wise Classification

### Pattern 1: Database Queries in Notification Views (🔴 42 Files)
- **Problem:** `resources/views/notifications/all/...` aur `notifications/client/...` ke Blade views me notifications display karte waqt notification ke JSON payload data se direct `\App\Models\User::find(...)`, `\App\Models\Invoice::find(...)`, `\App\Models\Order::find(...)`, aur `\App\Models\Discussion::find(...)` run kiye ja rahe hain.
- **Impact (N+1 Nightmare):** Jab user notification dropdown kholta hai aur 20 notifications render hoti hain, to view layer se **20 se 40 extra database SELECT queries** trigger hoti hain!
- **Fix Direction:** Notifications format karne ke liye Notification resource / presenter layer ya notification class ke `toArray()` method me user name/avatar pre-embed karein, taake Blade me query ki zaroorat na rahe.

### Pattern 2: Database Queries in Modals, Components & Error Pages (🔴 51 Files)
- **Problem:**
  - `resources/views/components/today-attendance-modal.blade.php:46`: `\Illuminate\Support\Facades\DB::table('biometric_processed_attendances')->where('attendance_id', ...)->exists();`
  - `resources/views/components/today-attendance-modal.blade.php:60`: `\App\Models\Holiday::where('date', $todayDateStr)->first();`
  - `resources/views/components/late-arrival-modal.blade.php:39`: `\App\Models\EmployeeShift::where('company_id', ...)->first();`
  - `resources/views/errors/403.blade.php:7`: `\App\Models\GlobalSetting::first();`
- **Impact:** Modal load hone par unexpected DB queries execute hoti hain.
- **Fix Direction:** Controller / ViewComposer ke zariye data inject karein ya Session / Cache me store karein.

### Pattern 3: In-View Financial Math & Duration Calculations (🟡 118 Instances)
- **Problem:**
  - `resources/views/dashboard/employee/week_timelog.blade.php:28`: `{{ minute_to_hour($dateWiseTimelogs->sum('total_minutes') - $dateWiseTimelogBreak->sum('total_minutes')) }}`
  - `resources/views/timelogs/ajax/active_timer.blade.php:39`: `$totalMinutes = now()->diffInMinutes(...) - $myActiveTimer->breaks->sum('total_minutes');`
  - Invoices, Orders aur Credit Notes ke views me tax percentage, discount subtractions, aur line totals table rows ke andar calculate ho rahe hain.
- **Fix Direction:** Precompute line item totals and summary aggregates in the respective Controllers or FormRequests.

### Pattern 4: Inline Complex Permission & Role Matrices (🟡 604 Instances)
- **Problem:** Views me `@if(in_array('admin', user_roles()) || user()->permission('edit_invoice') == 'all' || ...)` jaise complex checks har action button aur table row me repeat ho rahe hain.
- **Fix Direction:** Laravel Policy classes (`InvoicePolicy@update`, `@can('update', $invoice)`) ya Controller me boolean flags pass karein.

---

## 🏆 2. Top 20 Hotspot Files in `resources/views`

| # | File Path | Total Findings | High (DB Queries) | Medium (Math / Logic) | Low (Counts) | Key Issues |
| :-: | :--- | :-: | :-: | :-: | :-: | :--- || **1** | `tasks/ajax/show.blade.php` | **25** | 0 | 24 | 1 | Heavy financial math / collection methods |
| **2** | `sections/menu.blade.php` | **20** | 0 | 20 | 0 | Heavy financial math / collection methods |
| **3** | `projects/show.blade.php` | **16** | 0 | 16 | 0 | Heavy financial math / collection methods |
| **4** | `projects/ajax/overview.blade.php` | **14** | 0 | 14 | 0 | Heavy financial math / collection methods |
| **5** | `employees/show.blade.php` | **12** | 0 | 12 | 0 | Heavy financial math / collection methods |
| **6** | `invoices/ajax/show.blade.php` | **12** | 0 | 12 | 0 | Heavy financial math / collection methods |
| **7** | `tickets/edit.blade.php` | **11** | 0 | 11 | 0 | Heavy financial math / collection methods |
| **8** | `layouts/app.blade.php` | **10** | 10 | 0 | 0 | Direct Model/DB queries in template |
| **9** | `projects/index.blade.php` | **10** | 0 | 10 | 0 | Heavy financial math / collection methods |
| **10** | `tasks/ajax/comments.blade.php` | **10** | 0 | 6 | 4 | Heavy financial math / collection methods |
| **11** | `projects/ajax/edit.blade.php` | **9** | 0 | 9 | 0 | Heavy financial math / collection methods |
| **12** | `projects/calendar.blade.php` | **9** | 0 | 9 | 0 | Heavy financial math / collection methods |
| **13** | `tasks/ajax/create.blade.php` | **9** | 1 | 8 | 0 | Direct Model/DB queries in template |
| **14** | `tasks/ajax/edit.blade.php` | **9** | 0 | 9 | 0 | Heavy financial math / collection methods |
| **15** | `leads/ajax/create.blade.php` | **8** | 0 | 8 | 0 | Heavy financial math / collection methods |
| **16** | `projects/ajax/create.blade.php` | **8** | 0 | 8 | 0 | Heavy financial math / collection methods |
| **17** | `estimates/ajax/show.blade.php` | **7** | 0 | 7 | 0 | Heavy financial math / collection methods |
| **18** | `leads/ajax/edit.blade.php` | **7** | 0 | 7 | 0 | Heavy financial math / collection methods |
| **19** | `messages/create.blade.php` | **7** | 0 | 7 | 0 | Heavy financial math / collection methods |
| **20** | `products/index.blade.php` | **7** | 0 | 7 | 0 | Heavy financial math / collection methods |

---

## 📋 3. High-Severity Database Queries in `resources/views` (Detailed Table)

| # | File | Line | Snippet | Expression | Kya Problem Hai | Suggested Fix |
| :-: | :--- | :-: | :--- | :--- | :--- | :--- || **1** | `components/auth.blade.php` | **L10** | `$pwaSettings = \App\Models\GlobalSetting::first();` | `\App\Models\GlobalSetting::first` | View me direct DB call | Controller / Presenter se data pass karein |
| **2** | `components/late-arrival-modal.blade.php` | **L39** | `?: \App\Models\EmployeeShift::where(&#039;company_id&#039;, company()?-&gt;id ?? 1)-&gt;fir...` | `\App\Models\EmployeeShift::where` | View me direct DB call | Controller / Presenter se data pass karein |
| **3** | `components/today-attendance-modal.blade.php` | **L46** | `|| \Illuminate\Support\Facades\DB::table(&#039;biometric_processed_attendances&#039;)...` | `DB::table` | View me direct DB call | Controller / Presenter se data pass karein |
| **4** | `components/today-attendance-modal.blade.php` | **L60** | `$isHoliday = \App\Models\Holiday::where(&#039;date&#039;, $todayDateStr)-&gt;first();` | `\App\Models\Holiday::where` | View me direct DB call | Controller / Presenter se data pass karein |
| **5** | `errors/403.blade.php` | **L7** | `$globalSetting = \App\Models\GlobalSetting::first();` | `\App\Models\GlobalSetting::first` | View me direct DB call | Controller / Presenter se data pass karein |
| **6** | `errors/404.blade.php` | **L7** | `$globalSetting = \App\Models\GlobalSetting::first();` | `\App\Models\GlobalSetting::first` | View me direct DB call | Controller / Presenter se data pass karein |
| **7** | `errors/file_not_found.blade.php` | **L12** | `$pwaSettings = \App\Models\GlobalSetting::first();` | `\App\Models\GlobalSetting::first` | View me direct DB call | Controller / Presenter se data pass karein |
| **8** | `errors/link-expired.blade.php` | **L11** | `$pwaSettings = \App\Models\GlobalSetting::first();` | `\App\Models\GlobalSetting::first` | View me direct DB call | Controller / Presenter se data pass karein |
| **9** | `layouts/app.blade.php` | **L13** | `$pwaSettings = ($pwaSettings &amp;&amp; $pwaSettings-&gt;id) ? \App\Models\Company::fi...` | `\App\Models\Company::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **10** | `layouts/app.blade.php` | **L170** | `@php $firebaseActive = \App\Models\FirebaseSetting::where(&#039;company_id&#039;, com...` | `\App\Models\FirebaseSetting::where` | View me direct DB call | Controller / Presenter se data pass karein |
| **11** | `layouts/app.blade.php` | **L183** | `window.savedNotificationIds = @json(\App\Models\UserNotificationFlag::where...` | `\App\Models\UserNotificationFlag::where` | View me direct DB call | Controller / Presenter se data pass karein |
| **12** | `layouts/app.blade.php` | **L184** | `window.doneNotificationIds = @json(\App\Models\UserNotificationFlag::where(...` | `\App\Models\UserNotificationFlag::where` | View me direct DB call | Controller / Presenter se data pass karein |
| **13** | `layouts/app.blade.php` | **L215** | `@php $firebaseActiveBanner = \App\Models\FirebaseSetting::where(&#039;company_id...` | `\App\Models\FirebaseSetting::where` | View me direct DB call | Controller / Presenter se data pass karein |
| **14** | `layouts/app.blade.php` | **L322** | `customDays: {!!  json_encode(\App\Models\GlobalSetting::getDaysOfWeek())!!}...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **15** | `layouts/app.blade.php` | **L323** | `customMonths: {!!  json_encode(\App\Models\GlobalSetting::getMonthsOfYear()...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **16** | `layouts/app.blade.php` | **L324** | `customOverlayMonths: {!!  json_encode(\App\Models\GlobalSetting::getMonthsO...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **17** | `layouts/app.blade.php` | **L346** | `&quot;monthNames&quot;: {!!  json_encode(\App\Models\GlobalSetting::getMonthsOfYear()...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **18** | `layouts/app.blade.php` | **L347** | `&quot;daysOfWeek&quot;: {!!  json_encode(\App\Models\GlobalSetting::getDaysOfWeek())!...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **19** | `layouts/public.blade.php` | **L13** | `$pwaSettings = ($pwaSettings &amp;&amp; $pwaSettings-&gt;id) ? \App\Models\Company::fi...` | `\App\Models\Company::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **20** | `layouts/public.blade.php` | **L192** | `customDays: {!!  json_encode(\App\Models\GlobalSetting::getDaysOfWeek())!!}...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **21** | `layouts/public.blade.php` | **L193** | `customMonths: {!!  json_encode(\App\Models\GlobalSetting::getMonthsOfYear()...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **22** | `layouts/public.blade.php` | **L194** | `customOverlayMonths: {!!  json_encode(\App\Models\GlobalSetting::getMonthsO...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **23** | `lead-form.blade.php` | **L349** | `customDays: {!!  json_encode(\App\Models\GlobalSetting::getDaysOfWeek())!!}...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **24** | `lead-form.blade.php` | **L350** | `customMonths: {!!  json_encode(\App\Models\GlobalSetting::getMonthsOfYear()...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **25** | `lead-form.blade.php` | **L351** | `customOverlayMonths: {!!  json_encode(\App\Models\GlobalSetting::getMonthsO...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **26** | `leave-settings/ajax/general.blade.php` | **L21** | `@foreach(\App\Models\GlobalSetting::getMonthsOfYear() as $month)` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **27** | `notification-settings/ajax/status-header.blade.php` | **L2** | `$smtpStatus = \App\Models\SmtpSetting::first();` | `\App\Models\SmtpSetting::first` | View me direct DB call | Controller / Presenter se data pass karein |
| **28** | `notification-settings/ajax/status-header.blade.php` | **L3** | `$pusherStatus = \App\Models\PusherSetting::first();` | `\App\Models\PusherSetting::first` | View me direct DB call | Controller / Presenter se data pass karein |
| **29** | `notification-settings/ajax/status-header.blade.php` | **L4** | `$pushStatus = \App\Models\PushNotificationSetting::first();` | `\App\Models\PushNotificationSetting::first` | View me direct DB call | Controller / Presenter se data pass karein |
| **30** | `notification-settings/ajax/status-header.blade.php` | **L5** | `$slackStatus = \App\Models\SlackSetting::first();` | `\App\Models\SlackSetting::first` | View me direct DB call | Controller / Presenter se data pass karein |
| **31** | `notification-settings/ajax/status-header.blade.php` | **L6** | `$whatsappStatus = \App\Models\NotificationIntegration::where(&#039;company_id&#039;, ...` | `\App\Models\NotificationIntegration::where` | View me direct DB call | Controller / Presenter se data pass karein |
| **32** | `notification-settings/ajax/status-header.blade.php` | **L7** | `$firebaseStatus = \App\Models\FirebaseSetting::where(&#039;company_id&#039;, company(...` | `\App\Models\FirebaseSetting::where` | View me direct DB call | Controller / Presenter se data pass karein |
| **33** | `notifications/all/birthday_reminder.blade.php` | **L15** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;birthday_na...` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **34** | `notifications/all/contract_signed.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;client_id&#039;]...` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **35** | `notifications/all/expense_recurring_status.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **36** | `notifications/all/invoice_payment_received.blade.php` | **L2** | `$notificationUser = \App\Models\Invoice::find($notification-&gt;data[&#039;id&#039;]);` | `\App\Models\Invoice::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **37** | `notifications/all/lead_agent_assigned.blade.php` | **L4** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;added_by&#039;])...` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **38** | `notifications/all/lead_agent_assigned.blade.php` | **L8** | `$notificationUser = \App\Models\User::find(user()-&gt;id);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **39** | `notifications/all/leave_application.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **40** | `notifications/all/leave_status_approve.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **41** | `notifications/all/leave_status_reject.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **42** | `notifications/all/leave_status_update.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **43** | `notifications/all/multiple_leave_application.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **44** | `notifications/all/new_chat.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_one&#039;])...` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **45** | `notifications/all/new_customer.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **46** | `notifications/all/new_discussion.blade.php` | **L2** | `$discussion = \App\Models\Discussion::find($notification-&gt;data[&#039;id&#039;]);` | `\App\Models\Discussion::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **47** | `notifications/all/new_discussion.blade.php` | **L4** | `$notificationUser = \App\Models\User::find($discussion-&gt;user_id);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **48** | `notifications/all/new_discussion_mention.blade.php` | **L2** | `$discussion = \App\Models\Discussion::find($notification-&gt;data[&#039;id&#039;]);` | `\App\Models\Discussion::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **49** | `notifications/all/new_discussion_mention.blade.php` | **L4** | `$notificationUser = \App\Models\User::find($discussion-&gt;user_id);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **50** | `notifications/all/new_discussion_reply.blade.php` | **L5** | `$notificationUser = \App\Models\User::find($discussionReply-&gt;user_id);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **51** | `notifications/all/new_discussion_reply.blade.php` | **L7** | `$discussion = \App\Models\Discussion::find($notification-&gt;data[&#039;discussion_...` | `\App\Models\Discussion::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **52** | `notifications/all/new_discussion_reply.blade.php` | **L9** | `$notificationUser = \App\Models\User::find($discussion-&gt;user_id);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **53** | `notifications/all/new_expense_admin.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **54** | `notifications/all/new_expense_member.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **55** | `notifications/all/new_expense_recurring_member.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **56** | `notifications/all/new_expense_status.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **57** | `notifications/all/new_leave_request.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **58** | `notifications/all/new_mention_chat.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_one&#039;])...` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **59** | `notifications/all/new_order.blade.php` | **L2** | `$user =  \App\Models\Order::find($notification-&gt;data[&#039;id&#039;])-&gt;client;` | `\App\Models\Order::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **60** | `notifications/all/new_product_purchase_request.blade.php` | **L2** | `$notificationUser = \App\Models\Invoice::find($notification-&gt;data[&#039;id&#039;]);` | `\App\Models\Invoice::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **61** | `notifications/all/new_rating.blade.php` | **L2** | `$notificationUser = \App\Models\Project::find($notification-&gt;data[&#039;id&#039;]);` | `\App\Models\Project::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **62** | `notifications/all/new_ticket_reply.blade.php` | **L3** | `$ticketReply = \App\Models\Ticket::find($notification-&gt;data[&#039;id&#039;]);` | `\App\Models\Ticket::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **63** | `notifications/all/new_ticket_requester.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **64** | `notifications/all/project_note_mention.blade.php` | **L4** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **65** | `notifications/all/shift_change_request.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **66** | `notifications/all/shift_change_request.blade.php` | **L3** | `$shift = \App\Models\EmployeeShift::find($notification-&gt;data[&#039;new_shift_id&#039;...` | `\App\Models\EmployeeShift::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **67** | `notifications/all/shift_change_status.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **68** | `notifications/all/shift_change_status.blade.php` | **L3** | `$shift = \App\Models\EmployeeShift::find($notification-&gt;data[&#039;new_shift_id&#039;...` | `\App\Models\EmployeeShift::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **69** | `notifications/all/shift_scheduled.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **70** | `notifications/all/shift_scheduled.blade.php` | **L3** | `$shift = \App\Models\EmployeeShift::find($notification-&gt;data[&#039;shift_id&#039;]);` | `\App\Models\EmployeeShift::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **71** | `notifications/all/task_comment.blade.php` | **L3** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **72** | `notifications/all/task_comment_mention.blade.php` | **L4** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **73** | `notifications/all/task_completed.blade.php` | **L2** | `$notificationUser = \App\Models\TaskHistory::where(&#039;task_id&#039;, $notification...` | `\App\Models\TaskHistory::where` | View me direct DB call | Controller / Presenter se data pass karein |
| **74** | `notifications/all/task_note_mention.blade.php` | **L4** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **75** | `notifications/all/task_updated.blade.php` | **L2** | `$notificationUser = \App\Models\TaskHistory::where(&#039;task_id&#039;, $notification...` | `\App\Models\TaskHistory::where` | View me direct DB call | Controller / Presenter se data pass karein |
| **76** | `notifications/client/new_chat.blade.php` | **L2** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_one&#039;])...` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **77** | `notifications/client/new_discussion_reply.blade.php` | **L5** | `$notificationUser = \App\Models\User::find($discussionReply-&gt;user_id);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **78** | `notifications/client/new_discussion_reply.blade.php` | **L7** | `$discussion = \App\Models\Discussion::find($notification-&gt;data[&#039;discussion_...` | `\App\Models\Discussion::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **79** | `notifications/client/new_discussion_reply.blade.php` | **L9** | `$notificationUser = \App\Models\User::find($discussion-&gt;user_id);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **80** | `notifications/client/new_ticket_reply.blade.php` | **L3** | `$ticketReply = \App\Models\Ticket::find($notification-&gt;data[&#039;id&#039;]);` | `\App\Models\Ticket::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **81** | `notifications/client/new_ticket_reply.blade.php` | **L8** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **82** | `notifications/client/new_ticket_requester.blade.php` | **L3** | `$ticketReply = \App\Models\Ticket::find($notification-&gt;data[&#039;id&#039;]);` | `\App\Models\Ticket::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **83** | `notifications/client/new_ticket_requester.blade.php` | **L8** | `$notificationUser = \App\Models\User::find($notification-&gt;data[&#039;user_id&#039;]);` | `\App\Models\User::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **84** | `notifications/client/payment_reminder.blade.php` | **L2** | `$notificationUser = \App\Models\Invoice::find($notification-&gt;data[&#039;id&#039;]);` | `\App\Models\Invoice::find` | View me direct DB call | Controller / Presenter se data pass karein |
| **85** | `notifications/client/task_updated.blade.php` | **L2** | `$notificationUser = \App\Models\TaskHistory::where(&#039;task_id&#039;, $notification...` | `\App\Models\TaskHistory::where` | View me direct DB call | Controller / Presenter se data pass karein |
| **86** | `proposal.blade.php` | **L575** | `customDays: {!!  json_encode(\App\Models\GlobalSetting::getDaysOfWeek())!!}...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **87** | `proposal.blade.php` | **L576** | `customMonths: {!!  json_encode(\App\Models\GlobalSetting::getMonthsOfYear()...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **88** | `proposal.blade.php` | **L577** | `customOverlayMonths: {!!  json_encode(\App\Models\GlobalSetting::getMonthsO...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **89** | `shift-rosters/ajax/summary_data.blade.php` | **L18** | `@foreach(\App\Models\GlobalSetting::getMonthsOfYear(&#039;M&#039;) as $key=&gt;$monthOfY...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **90** | `tasks/ajax/create.blade.php` | **L70** | `{{--                        @elseif($projects-&gt;count() &gt; \App\Models\Global...` | `\App\Models\GlobalSetting::SELECT` | View me direct DB call | Controller / Presenter se data pass karein |
| **91** | `ticket-form.blade.php` | **L341** | `customDays: {!!  json_encode(\App\Models\GlobalSetting::getDaysOfWeek())!!}...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **92** | `ticket-form.blade.php` | **L342** | `customMonths: {!!  json_encode(\App\Models\GlobalSetting::getMonthsOfYear()...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
| **93** | `ticket-form.blade.php` | **L343** | `customOverlayMonths: {!!  json_encode(\App\Models\GlobalSetting::getMonthsO...` | `\App\Models\GlobalSetting::get` | View me direct DB call | Controller / Presenter se data pass karein |
