-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Sep 16, 2025 at 10:06 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `newspulse`
--

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `categoryId` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `createdAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `categories`
--

INSERT INTO `categories` (`categoryId`, `name`, `description`, `createdAt`) VALUES
(1, 'Business', 'News related to business and finance', '2025-09-13 15:59:09'),
(2, 'Technology', 'Latest tech innovations and trends', '2025-09-13 15:59:09'),
(3, 'Health', 'Health and medical updates', '2025-09-13 15:59:09'),
(4, 'Sports', 'Sports events and updates', '2025-09-13 15:59:09');

-- --------------------------------------------------------

--
-- Table structure for table `comments`
--

CREATE TABLE `comments` (
  `commentId` int(11) NOT NULL,
  `postId` int(11) NOT NULL,
  `userId` int(11) NOT NULL,
  `content` text NOT NULL,
  `createdAt` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `contacts`
--

CREATE TABLE `contacts` (
  `contactId` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `createdAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `posts`
--

CREATE TABLE `posts` (
  `postId` int(11) NOT NULL,
  `userId` int(11) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `content` text DEFAULT NULL,
  `status` enum('draft','pending','approved','cancelled') DEFAULT 'pending',
  `likes` int(11) DEFAULT 0,
  `views` int(11) DEFAULT 0,
  `featured` tinyint(1) DEFAULT 0,
  `image` varchar(255) DEFAULT '/public/img/default-image.jpg',
  `createdAt` timestamp NOT NULL DEFAULT current_timestamp(),
  `categoryId` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `posts`
--

INSERT INTO `posts` (`postId`, `userId`, `title`, `content`, `status`, `likes`, `views`, `featured`, `image`, `createdAt`, `categoryId`) VALUES
(1, 1, 'Global Markets Surge Amid Inflation Concerns', 'Stock markets worldwide experienced a dramatic surge on September 13, 2025, as investors responded to the latest inflation data released by the International Monetary Fund. The global inflation rate, reported at 3.2% year-over-year, has sparked optimism among traders who anticipate a robust economic recovery. Major indices, including the Dow Jones Industrial Average and the FTSE 100, rose by over 2% in early trading, with tech stocks leading the charge. Analysts attribute this rally to a combination of reduced supply chain disruptions and renewed consumer confidence post-pandemic. However, some experts caution that this upswing may be short-lived if central banks tighten monetary policies. \"We’re seeing a delicate balance between growth and inflation control,\" said Dr. Emily Carter, a senior economist at Goldman Sachs. The energy sector also saw gains, with oil prices stabilizing at $75 per barrel. Investors are now eyeing next week’s Federal Reserve meeting for further cues. This surge marks a pivotal moment for global markets, with potential implications for small businesses and international trade policies in the coming months...', 'approved', 0, 4500, 1, 'public/uploads/posts/market-surge.jpg', '2025-09-13 09:00:00', 1),
(2, 1, 'AI Breakthrough Revolutionizes Healthcare', 'A groundbreaking artificial intelligence model, developed by xAI and unveiled on September 12, 2025, is set to transform healthcare by achieving a 98% accuracy rate in diagnosing rare diseases. The model, dubbed \"MediAI,\" analyzes medical imaging and patient data with unprecedented precision, outpacing traditional diagnostic methods. Announced at the Global Tech Summit in Silicon Valley, the innovation promises to reduce misdiagnoses, which affect millions annually. \"This is a game-changer for personalized medicine,\" stated Dr. Raj Patel, lead researcher at xAI. The technology leverages deep learning algorithms trained on a dataset of over 10 million medical records, enabling it to identify patterns invisible to the human eye. Early trials in partnership with Johns Hopkins Hospital have shown a 40% decrease in diagnostic time for conditions like ALS and cystic fibrosis. However, privacy advocates raise concerns about data security, urging strict regulations. The rollout is scheduled for Q1 2026, with plans to integrate MediAI into hospitals worldwide, potentially saving countless lives and reshaping the healthcare landscape...', 'approved', 0, 3200, 0, 'public/uploads/posts/ai-healthcare.jpg', '2025-09-12 13:30:00', 2),
(3, 1, 'New Vaccine Rollout Begins in West Africa', 'A historic vaccine campaign targeting malaria kicked off in West Africa on September 11, 2025, bringing hope to millions in the region. Led by the World Health Organization and local governments, the initiative introduces a new malaria vaccine, RTS,S, which has shown a 30% reduction in cases during pilot programs in Ghana and Kenya. The rollout began in Lagos, Nigeria, with health officials administering the first doses to children under five, the most vulnerable group. \"This is a monumental step toward eradicating malaria,\" said Dr. Amina Bello, WHO Regional Director. The vaccine, combined with bed nets and insecticides, aims to cut mortality rates by half within five years. Challenges remain, including logistical hurdles in rural areas and vaccine hesitancy fueled by misinformation. Community leaders are collaborating with health workers to educate the public. With over 200 million cases annually, this campaign could save thousands of lives, marking a turning point in global health efforts against one of the world’s deadliest diseases...', 'approved', 0, 1800, 0, 'public/uploads/posts/vaccine-rollout.jpg', '2025-09-11 08:15:00', 3),
(4, 1, 'Nigeria Wins African Cup of Nations 2025', 'The Super Eagles of Nigeria emerged victorious in the African Cup of Nations 2025, defeating Ghana 2-1 in a nail-biting final on September 10, 2025, at the Stade de l’Amitié in Libreville, Gabon. Victor Osimhen scored the decisive goal in the 87th minute, capping a thrilling match that saw both teams trade leads. Nigeria’s defense held firm against Ghana’s relentless attacks, with goalkeeper Maduka Okoye making a series of spectacular saves. The win marks Nigeria’s fourth ACN title, sparking nationwide celebrations. Coach José Peseiro praised the team’s resilience: \"This victory is for every Nigerian who believed in us.\" Ghana’s coach, Otto Addo, acknowledged his team’s effort despite the loss. The tournament, attended by over 50,000 fans, highlighted African football’s growing global influence. Nigeria will now prepare for the FIFA World Cup qualifiers, with fans eagerly anticipating their next challenge on the international stage...', 'approved', 0, 2500, 0, 'public/uploads/posts/acn-win.jpg', '2025-09-10 17:45:00', 4);

-- --------------------------------------------------------

--
-- Table structure for table `streams`
--

CREATE TABLE `streams` (
  `streamId` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `startTime` datetime NOT NULL,
  `endTime` datetime DEFAULT NULL,
  `streamUrl` varchar(255) DEFAULT NULL,
  `image` varchar(255) DEFAULT '/public/img/default-image.jpg',
  `createdAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `streams`
--

INSERT INTO `streams` (`streamId`, `title`, `description`, `startTime`, `endTime`, `streamUrl`, `image`, `createdAt`) VALUES
(1, 'Live: Economic Outlook 2025', 'Join leading economists for an in-depth analysis of the global economic forecast, covering inflation trends, market predictions, and policy impacts, airing live on September 14, 2025.', '2025-09-14 15:00:00', '2025-09-14 16:30:00', 'https://youtube.com/live/economic-outlook', 'public/uploads/streams/economic-outlook.jpg', '2025-09-13 17:26:38'),
(2, 'Tech Summit Keynote', 'Experience the keynote address from the 2025 Tech Summit, featuring cutting-edge AI innovations and industry leaders, scheduled for September 15, 2025.', '2025-09-15 10:00:00', '2025-09-15 11:30:00', 'https://twitch.tv/tech-summit-2025', 'public/uploads/streams/tech-summit.jpg', '2025-09-13 17:26:38'),
(3, 'Health Awareness Webinar', 'Participate in a live webinar exploring mental health strategies and coping mechanisms, hosted by health experts, set for September 16, 2025.', '2025-09-16 13:00:00', '2025-09-16 14:00:00', 'https://zoom.us/webinar/health-awareness', 'public/uploads/streams/health-webinar.jpg', '2025-09-13 17:26:38');

-- --------------------------------------------------------

--
-- Table structure for table `subscribers`
--

CREATE TABLE `subscribers` (
  `subId` int(11) NOT NULL,
  `email` varchar(255) NOT NULL,
  `createdAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `userId` int(11) NOT NULL,
  `first_name` varchar(50) DEFAULT NULL,
  `second_name` varchar(50) DEFAULT NULL,
  `email` varchar(255) NOT NULL,
  `passwordHash` varchar(255) NOT NULL,
  `role` enum('user','admin') DEFAULT 'user',
  `following` int(11) DEFAULT 0,
  `followers` int(11) DEFAULT 0,
  `google_id` varchar(255) DEFAULT NULL,
  `facebook_id` varchar(255) DEFAULT NULL,
  `createdAt` timestamp NOT NULL DEFAULT current_timestamp(),
  `avatar` varchar(255) DEFAULT '/public/img/default-image.jpg'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`userId`, `first_name`, `second_name`, `email`, `passwordHash`, `role`, `following`, `followers`, `google_id`, `facebook_id`, `createdAt`, `avatar`) VALUES
(1, NULL, NULL, 'admin@newspulse.com', '$2y$10$r8Wu3.EyVBLNmhW0o32GBuQKfnRa3pnfRjpejRbPBC8BwGqfJjkDe', 'admin', 0, 0, NULL, NULL, '2025-09-13 17:23:07', 'public/img/default-image.jpg'),
(2, 'Philip', 'Isah', 'isahphilip50@gmail.com', '$2y$10$3FPpQV3rdG0ZI78oZfaXrehFDL5JPI3OKR7WtgGJ2ErAFEbK4WnVG', 'user', 0, 0, NULL, NULL, '2025-09-16 00:56:16', '/public/img/default-image.jpg');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`categoryId`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `comments`
--
ALTER TABLE `comments`
  ADD PRIMARY KEY (`commentId`),
  ADD KEY `postId` (`postId`),
  ADD KEY `userId` (`userId`);

--
-- Indexes for table `contacts`
--
ALTER TABLE `contacts`
  ADD PRIMARY KEY (`contactId`);

--
-- Indexes for table `posts`
--
ALTER TABLE `posts`
  ADD PRIMARY KEY (`postId`),
  ADD KEY `userId` (`userId`),
  ADD KEY `categoryId` (`categoryId`);

--
-- Indexes for table `streams`
--
ALTER TABLE `streams`
  ADD PRIMARY KEY (`streamId`);

--
-- Indexes for table `subscribers`
--
ALTER TABLE `subscribers`
  ADD PRIMARY KEY (`subId`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`userId`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `categoryId` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `comments`
--
ALTER TABLE `comments`
  MODIFY `commentId` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `contacts`
--
ALTER TABLE `contacts`
  MODIFY `contactId` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `posts`
--
ALTER TABLE `posts`
  MODIFY `postId` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `streams`
--
ALTER TABLE `streams`
  MODIFY `streamId` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `subscribers`
--
ALTER TABLE `subscribers`
  MODIFY `subId` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `userId` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `comments`
--
ALTER TABLE `comments`
  ADD CONSTRAINT `comments_ibfk_1` FOREIGN KEY (`postId`) REFERENCES `posts` (`postId`),
  ADD CONSTRAINT `comments_ibfk_2` FOREIGN KEY (`userId`) REFERENCES `users` (`userId`);

--
-- Constraints for table `posts`
--
ALTER TABLE `posts`
  ADD CONSTRAINT `posts_ibfk_1` FOREIGN KEY (`userId`) REFERENCES `users` (`userId`),
  ADD CONSTRAINT `posts_ibfk_2` FOREIGN KEY (`categoryId`) REFERENCES `categories` (`categoryId`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
