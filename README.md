<div align="center">
<img src="https://raw.githubusercontent.com/nzjealousy/ApolloLyre/main/Website/Assets/apollo-lyre-icon.png"  alt="Apollo Lyre logo" width="150">

<h1 align="center">🎵Apollo Lyre: WEB-BASED MUSIC LIBRARY, PLAYLIST AND TRACK MANAGEMENT SYSTEM</h1>

**Organise your music. Understand your listening. All in one place.**

![Course](https://img.shields.io/badge/Course-CSC264-6C3FC5?style=for-the-badge)
![Type](https://img.shields.io/badge/Type-Web%20App-1DB954?style=for-the-badge)
![Spotify](https://img.shields.io/badge/Integrates-Spotify%20Web%20API-1DB954?style=for-the-badge&logo=spotify&logoColor=white)
![Status](https://img.shields.io/badge/Status-In%20Development-F5A623?style=for-the-badge)

</div>

---

## 📖 About

**Apollo Lyre: "NEAT" Music Manager** is a web-based tool that connects to your **Spotify** account so you can manage your songs, build playlists, and view your listening analytics, all in one clean and simple place.

The name comes from **Apollo**, the Greek god of music, and the **lyre**, the instrument associated with him.

This project was created for **CSC264 – Introduction to Web and Mobile Application** (Diploma in Computer Science, CDCS110) at Universiti Teknologi MARA (UiTM), Semester March 2026 – August 2026.

---

## 🤔 The Problem

Streaming gives us millions of songs, but the tools to understand and manage our listening are limited:

| Problem | What it means |
| --- | --- |
| 📉 **Limited listening stats** | Spotify shows recent plays, top songs and a yearly Wrapped, but no full listening history. |
| ⏳ **Playlists take effort** | Songs are searched for and added one by one, then renamed and reordered by hand. |
| 🗂️ **Saved songs are disorganised** | One long list with no mood or activity tags. |
| 🧩 **Tools are scattered** | Stats live in services like Last.fm or stats.fm, while songs live in streaming apps. |

**NEAT brings it all together in one platform.**

---

## 📸 Screenshots

| Dashboard | Music Library |
| --- | --- |
| ![Dashboard](Website/Assets/screenshots/dashboard.png) | ![Music Library](Website/Assets/screenshots/library.png) |
| **Playlists** | **Listening Analytics** |
| ![Playlists](Website/Assets/screenshots/playlists.png) | ![Listening Analytics](Website/Assets/screenshots/analytics.png) |

---

## ✨ Features

### 🎧 Music Management
- Search Spotify and save songs to your library (if Spotify is rate limiting the app, search covers the songs you already have)
- Browse your library by recently added, artists or albums
- Create, edit, reorder and delete playlists, synced with your Spotify playlists
- Add your own **tags** (e.g. study, workout, chill) to library songs and playlists

### 📊 Listening Analytics
- Recent plays imported from Spotify when you use the app (at most once an hour)
- Import your full **Spotify streaming history** (JSON or zip)
- Totals, listening over time, time of day and top genres for 7 days, last month or this year
- Most and least played songs and artists, and a searchable listening history
- Dashboard with weekly activity, top tracks and your playlists

Statistics count plays from the current calendar year.

### 👤 Account
- Register, log in and edit your profile, including a profile photo
- Connect or disconnect Spotify at any time
- Delete your account

### 🔒 Privacy and Ethics
- Spotify is connected **only with your consent**
- Passwords are stored **hashed**
- Deleting your account removes your stored user data
- Follows [Spotify's developer terms](https://developer.spotify.com/terms) and only uses data the API allows

---

## 🧱 System Modules

| Module | What it does |
| --- | --- |
| 👤 **User Management** | Register, login/logout, profile, account deletion |
| 🎶 **Music and Playlist Management** | Search, save and tag songs; create and edit playlists |
| 📈 **Listening Analytics** | History, totals, top and least played songs and artists, genres |

---

## 🛠️ Tech Stack

| Layer | Technology |
| --- | --- |
| Frontend | HTML, CSS, JavaScript |
| Backend | PHP 8 |
| Database | MySQL / MariaDB |
| API | Spotify Web API |

---

## 🚀 Getting Started

### Prerequisites
- [XAMPP](https://www.apachefriends.org/) (Apache, PHP 8, MariaDB) with the `curl`, `gd`, `mbstring`, `pdo_mysql` and `zip` PHP extensions enabled
- A [Spotify Developer](https://developer.spotify.com/) account with an app created

### Installation

1. Clone the repository: `git clone https://github.com/nzjealousy/ApolloLyre.git`
2. Copy the contents of `Website/` into `htdocs/apollo_lyre/`.
3. Start Apache and MySQL in XAMPP.
4. Import `database.sql` (phpMyAdmin → Import, or `mysql -u root < database.sql`). It holds the table structure only.

The app connects to MySQL on `localhost` as `root` with no password (the XAMPP default). Change `includes/db.php` if yours differs.

### Configuration

1. Create an app in the [Spotify Developer Dashboard](https://developer.spotify.com/dashboard).
2. Add this Redirect URI exactly: `https://127.0.0.1/apollo_lyre/spotify_callback.php`
3. Copy `includes/config.example.php` to `includes/config.php` and fill in your Client ID and Client Secret. The Last.fm key (for genres) is free. Never commit `config.php`.
4. Open `https://127.0.0.1/apollo_lyre/` and accept the self-signed certificate warning once. Register an account, then connect Spotify from your profile.

---

## 📁 Project Structure

```
ApolloLyre/
├── Website/
│   ├── *.php          # pages
│   ├── includes/      # shared PHP and config
│   ├── Assets/        # images and proposed designs
│   ├── database.sql   # table structure
│   ├── script.js
│   └── style.css
└── README.md
```

---

## 👥 Team

| Name | Role |
| --- | --- |
| **Nicholas Langit** | Project Manager |
| **Taufiqurrijal Bin Adey** | Lead Developer (Spotify Web API integration) |
| **Aina Maisara Binti Nazaruddin** | Database Designer |
| **Izzati Najihah Bt Arman** | Interface Designer (UX) |

**Supervisor / Lecturer:** Madam Ketty Anak Chachil

---

## 🗓️ Project Timeline

| Phase | Status |
| --- | --- |
| Project proposal | ✅ Done |
| Web app storyboard | ✅ Done |
| Development | 🔄 In progress |
| Testing and finalising | ⏳ Upcoming |
| Final report | ⏳ Upcoming |

---

## 📚 References

- [Spotify Developer Terms](https://developer.spotify.com/terms)
- [Spotify Web API Changelog: February 2026](https://developer.spotify.com/documentation/web-api/references/changes/february-2026)
- [Update on Developer Access and Platform Security](https://developer.spotify.com/blog/2026-02-06-update-on-developer-access-and-platform-security)
- [Last.fm](https://www.last.fm/home)

---

## 📄 License and Disclaimer

This is a student project for academic purposes. It is not affiliated with or endorsed by Spotify.

<div align="center">

Made with 🎶 by the Apollo Lyre team

</div>
