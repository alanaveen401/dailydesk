-- create database dailydesk;
-- use dailydesk;

-- create table users(
-- 		id int auto_increment primary key,
--         username varchar(50) not null,
--         email varchar(100) unique not null,
--         password varchar(255) not null,
--         created_at timestamp default current_timestamp
        

-- );

-- create table tasks(
-- 		id int auto_increment primary key,
--         user_id int,
--         task_name varchar(255) not null,
--         status enum('Pending','Completed') default 'Pending',
--         created_at date,
--         created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
--         foreign key (user_id) references users(id)
        

-- );

-- create table books(
-- 		id int auto_increment primary key,
--         user_id int,
--         book_name varchar(255) not null,
--         author_name varchar(255),
--         created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
--         status enum('Reading','Completed') default 'Reading',
        
--         foreign key (user_id) references users(id)
        
-- );

-- create table diary(
-- 		id int auto_increment primary key,
--         user_id int,
--         entry_date date,
--         mood varchar(30),
--         created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
--         entry_text text,
--         created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
--         foreign key (user_id) references users(id)
-- );

-- create table transactions(
-- 		id int auto_increment primary key,
--         user_id int,
--         amount decimal(10,2),
--         category varchar(100),
--         transaction_type enum('Income','Expense'),
--         transaction_date date,
--         created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
--         foreign key (user_id) references user(id)
-- );

-- create table savings(
-- 		id int auto_increment primary key,
--         user_id int,
--         amount decimal(10,2),
--         foreign key (user_id) references users(id)
-- );


-- ============================================
-- DailyDesk Database Schema (Supabase / PostgreSQL)
-- ============================================
-- Note: Supabase uses PostgreSQL, not MySQL.
-- Syntax changes from your original MySQL version:
--   auto_increment        -> GENERATED ALWAYS AS IDENTITY
--   enum('a','b')          -> CHECK (col IN ('a','b'))
--   create database/use   -> not needed (Supabase gives you one database already)
-- ============================================

-- USERS TABLE
create table users (
    id int auto_increment primary key,
    username varchar(50) unique not null,
    email varchar(100) unique not null,
    password varchar(255) not null,
    reading_goal int default 12,   -- Book Tracker: target books to read this year
    created_at timestamp default current_timestamp
);

-- TASKS TABLE (Task Manager tool)
create table tasks (
    id int auto_increment primary key,
    user_id bigint not null references users(id) on delete cascade,
    task_name varchar(255) not null,
    status varchar(20) default 'Pending' check (status in ('Pending','Completed')),
    category varchar(30) default 'Other',
    created_at timestamp default current_timestamp
);

-- BOOKS TABLE (Book Tracker tool)
create table books (
    id int auto_increment primary key,
    user_id bigint not null references users(id) on delete cascade,
    book_name varchar(255) not null,
    author_name varchar(255),
    status varchar(20) default 'To Read' check (status in ('To Read','Reading','Completed')),
    is_favorite tinyint(1) default 0,
    rating tinyint default 0,          -- 0 = unrated, 1-5 stars
    start_date date null,
    completion_date date null,
    progress_percent int default 0,
    notes text null,
    created_at timestamp default current_timestamp
);

-- DIARY TABLE (Personal Diary tool)
create table diary (
    id int auto_increment primary key,
    user_id bigint not null references users(id) on delete cascade,
    entry_date date not null,
    mood varchar(30),
    entry_text text not null,
    entry_time varchar(10), -- HH:MM, set by diary.php when an entry is saved
    tags varchar(255) null, -- space-separated hashtags, e.g. "#Productive #Learning"
    created_at timestamp default current_timestamp,
    -- one diary entry per user per day, matches your "only 1 entry/day" rule
    unique (user_id, entry_date)
);

-- TRANSACTIONS TABLE (Money Tracker - expenses & balance additions)
create table transactions (
    id int auto_increment primary key,
    user_id bigint not null references users(id) on delete cascade,
    amount decimal(10,2) not null,
    category varchar(100),         -- fixed dropdown category, e.g. "Food", "Travel"
    expense_name varchar(150),     -- free-text label the user typed, e.g. "fried rice"
    transaction_type varchar(20) not null check (transaction_type in ('Income','Expense')),
    transaction_date date default current_date,
    created_at timestamp default current_timestamp
);

-- SAVINGS TABLE (Money Tracker - hidden savings tab)
-- one row per user, holding their running total
create table savings (
    id int auto_increment primary key,
    user_id bigint unique not null references users(id) on delete cascade,
    amount decimal(10,2) default 0,
    updated_at timestamp default current_timestamp
);

-- BALANCES TABLE (Money Tracker - current spendable balance)
-- one row per user; money.php reads/writes this directly, separate from
-- the transactions log (transactions only records Expense history).
create table balances (
    id int auto_increment primary key,
    user_id bigint unique not null references users(id) on delete cascade,
    amount decimal(10,2) default 0,
    updated_at timestamp default current_timestamp
);

-- RECURRING TASKS TABLE (Task Manager - daily recurring task chips)
create table recurring_tasks (
    id int auto_increment primary key,
    user_id bigint not null references users(id) on delete cascade,
    task_name varchar(255) not null,
    category varchar(30) default 'Other',
    created_at timestamp default current_timestamp
);