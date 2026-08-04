# Daily Desk

Personal productivity hub — Task Manager, Money Tracker, Book Tracker, and Diary, with an integrated AI assistant (Extera).

## Tools
- ✅ Task Manager — to-do list with recurring tasks and progress tracking
- 💰 Money Tracker — balance, expenses, and savings
- 📚 Book Tracker — reading list with progress
- 📔 Diary — daily journal with mood tracking and streaks

## Setup
1. Import `database-dd.sql` into MySQL
2. Copy `gemini-config-example.php` to `gemini-config.php` and add your Gemini API key
3. Update `conn.php` with your database credentials

## Roadmap — v2 Upgrades

### ✅ Task Manager v2
- [ ] Full-width dashboard layout
- [ ] Stat cards: Total, Pending, Completed, Today's Progress %
- [ ] Search bar (filter by task name)
- [ ] Status filter (All / Pending / Completed)
- [ ] Task categories (Work/Study/Personal/Health/Other) with sidebar counts + filtering
- [ ] 7-day task streak row

### 📚 Book Tracker v2
- [ ] Full-width dashboard layout
- [ ] Stat cards: Total Books, Reading, Completed, To Read
- [ ] Search bar (title/author)
- [ ] Status filter (All / Reading / Completed / To Read)
- [ ] Grid layout with per-book progress bar (no cover images)
- [ ] Reading goal counter (e.g. "X of 20 books this year")

### 📔 Diary v2
- [ ] Full-width two-column layout (calendar left, entries + stats right)
- [ ] Stats: Total Entries, This Month, Current Streak, Longest Streak
- [ ] Simple hashtag-style tags on entries, with tag counts

### 💰 Money Tracker v2
- [ ] Full-width dashboard layout
- [ ] Stat cards: Current Balance, Total Expenses (this month), Total Savings
- [ ] Recent Transactions list with category icons
- [ ] Quick Add buttons (Add Balance / Add Expense) with inline input


### 📧 Email Reminders 
- [ ] Daily scheduled check: has the user added a diary entry today? Do they have pending tasks?
- [ ] If yes, send a gentle reminder email nudging them back to Daily Desk
- [ ] Configurable send time (e.g. 6 PM)
- [ ] Requires: SMTP email sending (PHPMailer) + a scheduled task (cron job on real hosting, or Task Scheduler locally)

### 🧑 Profile 
- [ ] Replace 👤 emoji with a real avatar or a real photo next to the username in the header
