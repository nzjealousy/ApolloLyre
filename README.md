<div align="center">
<img src="https://raw.githubusercontent.com/nzjealousy/ApolloLyre/main/Website/Assets/apollo-lyre-icon.png" alt="Apollo Lyre logo" width="120">

# Apollo Lyre

A web app that keeps your Spotify listening history and playlists, and shows what you actually listen to.

![Course](https://img.shields.io/badge/course-CSC264-555?style=flat-square)
![Stack](https://img.shields.io/badge/stack-PHP%208%20%7C%20MySQL-555?style=flat-square)
![Status](https://img.shields.io/badge/status-in%20development-555?style=flat-square)

</div>

<img src="Website/Assets/screenshots/dashboard.png" alt="Apollo Lyre dashboard with weekly listening activity, top tracks and playlists">

## About

Apollo Lyre connects to your Spotify account so you can save songs, build playlists and see your listening stats in one place. The name comes from Apollo, the Greek god of music, and the lyre, the instrument associated with him.

It was built for CSC264 Introduction to Web and Mobile Application (Diploma in Computer Science, CDCS110) at Universiti Teknologi MARA (UiTM), March to August 2026.

## The problem

Streaming gives you millions of songs, but the tools to manage and understand your listening are limited.

| Problem | What it means |
| --- | --- |
| Limited listening stats | Spotify shows recent plays, top songs and a yearly Wrapped, but no full listening history. |
| Playlists take effort | Songs are searched for and added one by one, then renamed and reordered by hand. |
| Saved songs are disorganised | One long list with no mood or activity tags. |
| Tools are scattered | Stats live in services like Last.fm or stats.fm, while songs live in streaming apps. |

Apollo Lyre keeps all of this in one app.

## Screenshots

| Music library | Playlists | Listening analytics |
| --- | --- | --- |
| <img src="Website/Assets/screenshots/library.png" alt="Music library"> | <img src="Website/Assets/screenshots/playlists.png" alt="Playlists"> | <img src="Website/Assets/screenshots/analytics.png" alt="Listening analytics"> |

## Features

### Music management

- Search Spotify and save songs to your library. If Spotify is rate limiting the app, search covers the songs you already have.
- Browse your library by recently added, artists or albums.
- Create, edit, reorder and delete playlists, synced with your Spotify playlists.
- Add your own tags (for example study, workout, chill) to library songs and playlists.

### Listening analytics

- Recent plays are imported from Spotify when you use the app, at most once every 10 minutes.
- Import your full Spotify streaming history (JSON or zip).
- Totals, listening over time, time of day and top genres for 7 days, last month or this year.
- Most and least played songs and artists, and a searchable listening history.
- A dashboard with weekly activity, top tracks and your playlists.

Statistics count plays from the current calendar year.

### Account

- Register, log in and edit your profile, including a profile photo.
- Connect or disconnect Spotify at any time.
- Delete your account.

### Privacy

- Spotify is connected only with your consent.
- Passwords are stored hashed.
- Deleting your account removes your stored user data.
- The app follows [Spotify's developer terms](https://developer.spotify.com/terms) and only uses data the API allows.

## System modules

| Module | What it does |
| --- | --- |
| User management | Register, log in and out, profile, account deletion |
| Music and playlist management | Search, save and tag songs; create and edit playlists |
| Listening analytics | History, totals, top and least played songs and artists, genres |

## Tech stack

| Layer | Technology |
| --- | --- |
| Frontend | HTML, CSS, JavaScript |
| Backend | PHP 8 |
| Database | MySQL / MariaDB |
| API | Spotify Web API |

## Getting started

### Prerequisites

- [XAMPP](https://www.apachefriends.org/) (Apache, PHP 8, MariaDB) with the `curl`, `gd`, `mbstring`, `pdo_mysql` and `zip` PHP extensions enabled
- A [Spotify Developer](https://developer.spotify.com/) account with an app created

### Installation

1. Clone the repository: `git clone https://github.com/nzjealousy/ApolloLyre.git`
2. Copy the contents of `Website/` into `htdocs/apollo_lyre/`.
3. Start Apache and MySQL in XAMPP.
4. Import `database.sql` (phpMyAdmin, Import, or `mysql -u root < database.sql`). It holds the table structure only.

The app connects to MySQL on `localhost` as `root` with no password, the XAMPP default. Change `includes/db.php` if yours differs.

### Configuration

1. Create an app in the [Spotify Developer Dashboard](https://developer.spotify.com/dashboard).
2. Add this redirect URI exactly: `https://127.0.0.1/apollo_lyre/spotify_callback.php`
3. Copy `includes/config.example.php` to `includes/config.php` and fill in your client ID and client secret. The Last.fm key (for genres) is free. Never commit `config.php`.
4. Open `https://127.0.0.1/apollo_lyre/` and accept the self-signed certificate warning once. Register an account, then connect Spotify from your profile.

## Project structure

```
ApolloLyre/
├── Website/
│   ├── *.php          # pages
│   ├── includes/      # shared PHP and config
│   ├── Assets/        # images, screenshots and proposed designs
│   ├── database.sql   # table structure
│   ├── script.js
│   └── style.css
└── README.md
```

## Team

| Name | Role |
| --- | --- |
| Nicholas Langit | Project manager |
| Taufiqurrijal Bin Adey | Lead developer (Spotify Web API integration) |
| Aina Maisara Binti Nazaruddin | Database designer |
| Izzati Najihah Bt Arman | Interface designer (UX) |

Supervisor: Madam Ketty Anak Chachil

## Timeline

| Phase | Status |
| --- | --- |
| Project proposal | Done |
| Web app storyboard | Done |
| Development | In progress |
| Testing and finalising | Upcoming |
| Final report | Upcoming |

## References

- [Spotify Developer Terms](https://developer.spotify.com/terms)
- [Spotify Web API changelog: February 2026](https://developer.spotify.com/documentation/web-api/references/changes/february-2026)
- [Update on developer access and platform security](https://developer.spotify.com/blog/2026-02-06-update-on-developer-access-and-platform-security)
- [Last.fm](https://www.last.fm/home)

## License and disclaimer

This is a student project for academic purposes. It is not affiliated with or endorsed by Spotify.
