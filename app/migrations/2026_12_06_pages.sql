-- Day 3: static pages (About / Contact / Advertise / Privacy) and author support
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS pages (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug        VARCHAR(120) NOT NULL UNIQUE,
    title       VARCHAR(180) NOT NULL,
    body        MEDIUMTEXT NOT NULL,
    seo_title   VARCHAR(180) NULL,
    seo_description VARCHAR(320) NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO pages (slug, title, body, seo_description) VALUES
('about', 'About Sekunde FM',
 '<p>Sekunde FM is a Ghanaian radio station broadcasting from the Western Region, carrying news, current affairs, music and community conversation in Fante, Twi and English.</p>
  <p>Our newsroom covers the Western Region — Takoradi, Sekondi, Tarkwa and beyond — alongside national politics, business and sport. The station&rsquo;s promise is simple: <strong>Adze Papa Aba Fie</strong>.</p>
  <h2>What we do</h2>
  <ul>
    <li>Hourly news bulletins and breaking-news coverage</li>
    <li>Regional reporting that national outlets do not carry</li>
    <li>Live talk, sports commentary and music programming</li>
  </ul>
  <h2>Editorial standards</h2>
  <p>We verify before we publish, we correct errors openly, and we separate news from opinion. Story tips are welcome and confidential.</p>',
 'Who Sekunde FM is, where we broadcast from and how our newsroom works.'),

('contact', 'Contact Sekunde FM',
 '<p>Talk to the newsroom, the sales desk or the studio.</p>
  <h2>News tips</h2>
  <p>Send story tips, photos or audio to the newsroom. Confidentiality is respected for every source.</p>
  <h2>Advertising</h2>
  <p>For spot advertising, sponsorship and outside broadcasts, contact the sales team.</p>
  <h2>Studio</h2>
  <p>Request a song, join a phone-in or send a WhatsApp voice note during a live programme.</p>
  <h2>Write to us</h2>
  <p>Use the form on this page, or reach the newsroom through the station&rsquo;s official social accounts.</p>',
 'Reach the Sekunde FM newsroom, sales desk and studio.'),

('advertise', 'Advertise with Sekunde FM',
 '<p>Sekunde FM reaches listeners across the Western Region on air, and readers across Ghana online.</p>
  <h2>Why advertise with us</h2>
  <ul>
    <li>A regional audience that national platforms do not reach</li>
    <li>Newsroom credibility — your message sits beside verified reporting</li>
    <li>On-air, online and outside-broadcast packages</li>
  </ul>
  <h2>Formats</h2>
  <ul>
    <li>Leaderboard 728&times;90 — masthead and in-feed</li>
    <li>Medium rectangle 300&times;250 — article and section sidebars</li>
    <li>Sponsored content and programme sponsorship</li>
  </ul>
  <p>Ask for the current rate card and audience figures.</p>',
 'Advertising formats, sponsorship and audience information for Sekunde FM.'),

('privacy', 'Privacy Policy',
 '<p>This policy explains what Sekunde FM collects when you visit this website, and what we do with it.</p>
  <h2>What we collect</h2>
  <ul>
    <li>Aggregate, anonymous page-view counts (no personal profile is built)</li>
    <li>Messages you choose to send through a contact form</li>
  </ul>
  <h2>Cookies</h2>
  <p>The site uses a single functional session cookie. No advertising or tracking cookies are set by us.</p>
  <h2>Your data</h2>
  <p>We do not sell reader data. To ask what we hold about you, or to have it deleted, contact the newsroom.</p>
  <h2>Third parties</h2>
  <p>Embedded media (for example video or social posts) may set cookies controlled by those platforms.</p>',
 'How Sekunde FM handles reader data and cookies.')
ON DUPLICATE KEY UPDATE title = VALUES(title);
