-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 03, 2026 at 12:48 PM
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
-- Database: `trabahanap`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin_logs`
--

CREATE TABLE `admin_logs` (
  `id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `action` varchar(255) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `bookings`
--

CREATE TABLE `bookings` (
  `id` int(11) NOT NULL,
  `job_id` int(11) NOT NULL,
  `worker_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `status` enum('confirmed','ongoing','completed','cancelled') DEFAULT 'confirmed',
  `scheduled_date` date DEFAULT NULL,
  `scheduled_time` time DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bookings`
--

INSERT INTO `bookings` (`id`, `job_id`, `worker_id`, `client_id`, `status`, `scheduled_date`, `scheduled_time`, `notes`, `created_at`) VALUES
(1, 26, 3, 2, 'completed', NULL, NULL, NULL, '2026-09-11 07:16:06');

-- --------------------------------------------------------

--
-- Table structure for table `complaints`
--

CREATE TABLE `complaints` (
  `id` int(11) NOT NULL,
  `complainant_id` int(11) NOT NULL,
  `respondent_id` int(11) NOT NULL,
  `booking_id` int(11) DEFAULT NULL,
  `subject` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `status` enum('open','resolved','dismissed') DEFAULT 'open',
  `admin_remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `resolved_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `complaints`
--

INSERT INTO `complaints` (`id`, `complainant_id`, `respondent_id`, `booking_id`, `subject`, `description`, `status`, `admin_remarks`, `created_at`, `resolved_at`) VALUES
(5, 3, 19, NULL, 'Harassment or safety concern – Tile Installation', '[Job #22: Tile Installation] [Reported by the worker]', 'resolved', 'We will take action into this. Thank You!', '2026-12-01 06:39:19', '2026-12-02 00:43:11'),
(17, 2, 3, NULL, 'Did not show up – Jasper electrical company', '[Job #28: Jasper electrical company] [Reported by the client]', 'resolved', 'We check the messages and worker did not come.', '2026-12-02 00:28:45', '2026-12-02 00:31:07');

-- --------------------------------------------------------

--
-- Table structure for table `job_matches`
--

CREATE TABLE `job_matches` (
  `id` int(11) NOT NULL,
  `job_id` int(11) NOT NULL,
  `worker_id` int(11) NOT NULL,
  `status` enum('pending','accepted','declined','booked') DEFAULT 'pending',
  `matched_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `job_matches`
--

INSERT INTO `job_matches` (`id`, `job_id`, `worker_id`, `status`, `matched_at`) VALUES
(1, 2, 3, 'accepted', '2026-08-19 13:39:59'),
(2, 4, 6, 'accepted', '2026-08-20 02:20:24'),
(3, 5, 3, 'accepted', '2026-08-21 08:14:34'),
(4, 3, 7, 'pending', '2026-08-21 08:27:02'),
(5, 1, 7, 'pending', '2026-08-21 08:28:29'),
(6, 24, 4, 'pending', '2026-08-26 15:59:41'),
(7, 16, 3, 'pending', '2026-09-11 05:23:02'),
(8, 22, 3, 'accepted', '2026-09-11 06:16:12'),
(9, 26, 39, 'accepted', '2026-09-11 07:11:19'),
(10, 26, 3, 'accepted', '2026-09-11 07:11:51'),
(11, 26, 37, 'declined', '2026-09-11 07:20:56'),
(12, 27, 25, 'pending', '2026-10-09 04:15:52'),
(13, 27, 3, 'pending', '2026-10-16 00:12:16'),
(14, 28, 39, 'pending', '2026-10-16 00:17:51'),
(15, 28, 3, 'accepted', '2026-10-16 00:18:42');

-- --------------------------------------------------------

--
-- Table structure for table `job_requests`
--

CREATE TABLE `job_requests` (
  `id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `title` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `required_workers` int(11) NOT NULL,
  `preferred_date` date DEFAULT NULL,
  `preferred_time` time DEFAULT NULL,
  `estimated_days` decimal(6,2) DEFAULT NULL,
  `address` text NOT NULL,
  `budget` decimal(10,2) DEFAULT NULL,
  `status` enum('open','in_progress','completed','cancelled') DEFAULT 'open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `job_requests`
--

INSERT INTO `job_requests` (`id`, `client_id`, `category_id`, `title`, `description`, `required_workers`, `preferred_date`, `preferred_time`, `estimated_days`, `address`, `budget`, `status`, `created_at`) VALUES
(1, 2, 2, 'DODOTSWATERSTATION', 'Need ASAP!!!', 4, '2026-08-19', '08:56:00', 9.00, 'La Paz, Iloilo City', 550.00, 'open', '2026-08-19 12:56:50'),
(2, 2, 1, 'sadasasdas', 'asd', 2, '2026-07-30', '21:39:00', 2.00, 'La Paz, Iloilo City', 220.00, 'completed', '2026-08-19 13:39:21'),
(3, 2, 6, 'Water Boy', 'bj kay  boss', 10, '2026-08-19', '14:54:00', 99.99, 'bh', 350.00, 'open', '2026-08-19 13:54:22'),
(4, 2, 1, 'Construction', 'dgrtdfd', 12, '2026-08-30', '08:00:00', 99.99, 'La Paz, Iloilo City', 500.00, 'completed', '2026-08-20 02:14:50'),
(5, 2, 1, 'Porman', 'sdksnkjs', 12, '2026-08-24', '08:00:00', 99.99, 'La Paz, Iloilo City', 500.00, 'open', '2026-08-21 08:07:24'),
(6, 2, 1, 'Electrician for Rewiring', 'Work will start immediately. Budget negotiable.', 3, '2026-09-02', '09:17:00', 3.00, '83 Bonifacio St., Quezon City', 4604.00, 'open', '2026-08-26 15:58:32'),
(7, 2, 1, 'Painting Services Needed', 'Please contact ASAP. Must have own tools. References required.', 1, '2026-08-28', '14:22:00', 5.00, '28 Luna St., Iloilo City', 1672.00, 'open', '2026-08-26 15:58:32'),
(8, 2, 3, 'Garden Landscaping', 'Need skilled worker for urgent repair. Looking for experienced professional. Please contact ASAP. Need high-quality work.', 5, '2026-09-21', '11:30:00', 6.00, '14 Mabini St., Quezon City', 4313.00, 'in_progress', '2026-08-26 15:58:32'),
(9, 12, 6, 'Roof Repair', 'Looking for experienced professional. Budget negotiable. Prefer someone with experience in this field.', 3, '2026-09-02', '18:54:00', 1.00, '93 Bonifacio St., Baguio', 4224.00, 'completed', '2026-08-26 15:58:32'),
(10, 12, 4, 'Roof Repair', 'Looking for experienced professional. Project requires attention to detail. Need high-quality work.', 3, '2026-09-08', '15:51:00', 2.00, '5 Rizal St., Iloilo City', 4190.00, 'in_progress', '2026-08-26 15:58:32'),
(11, 12, 2, 'Roof Repair', 'Please contact ASAP. Budget negotiable. References required.', 1, '2026-09-13', '17:05:00', 4.00, '82 Del Pilar St., Iloilo City', 2117.00, 'open', '2026-08-26 15:58:32'),
(12, 13, 3, 'Window Replacement', 'Need skilled worker for urgent repair. Please contact ASAP. Must have own tools. References required.', 3, '2026-09-02', '10:01:00', 2.00, '20 Rizal St., Baguio', 3315.00, 'open', '2026-08-26 15:58:32'),
(13, 14, 5, 'Kitchen Renovation', 'Need skilled worker for urgent repair. Project requires attention to detail.', 3, '2026-09-16', '18:45:00', 1.00, '19 Mabini St., Caloocan', 2475.00, 'open', '2026-08-26 15:58:32'),
(14, 15, 5, 'Kitchen Renovation', 'Please contact ASAP. Must have own tools. Budget negotiable.', 4, '2026-09-15', '12:21:00', 5.00, '20 Del Pilar St., Manila', 3301.00, 'open', '2026-08-26 15:58:32'),
(15, 15, 5, 'Window Replacement', 'Need skilled worker for urgent repair. Work will start immediately. Budget negotiable. References required.', 4, '2026-09-04', '09:05:00', 6.00, '67 Mabini St., Pasig', 555.00, 'in_progress', '2026-08-26 15:58:32'),
(16, 16, 4, 'Roof Repair', 'Please contact ASAP. Prefer someone with experience in this field.', 3, '2026-09-11', '14:52:00', 3.00, '25 Luna St., Davao City', 2721.00, 'open', '2026-08-26 15:58:32'),
(17, 16, 2, 'Wall Patching and Painting', 'Looking for experienced professional. Please contact ASAP.', 3, '2026-09-24', '14:47:00', 4.00, '20 Rizal St., Makati', 3612.00, 'open', '2026-08-26 15:58:32'),
(18, 17, 3, 'House Cleaning Services', 'Looking for experienced professional. Must have own tools. Work will start immediately. References required.', 2, '2026-08-28', '09:46:00', 7.00, '31 Bonifacio St., Taguig', 3963.00, 'in_progress', '2026-08-26 15:58:32'),
(19, 17, 4, 'Door Installation', 'Need skilled worker for urgent repair. Project requires attention to detail. Work will start immediately.', 4, '2026-09-02', '12:50:00', 6.00, '53 Luna St., Baguio', 2348.00, 'completed', '2026-08-26 15:58:32'),
(20, 17, 5, 'Door Installation', 'Need skilled worker for urgent repair. Budget negotiable. Prefer someone with experience in this field.', 1, '2026-08-31', '09:51:00', 2.00, '7 Rizal St., Baguio', 4229.00, 'in_progress', '2026-08-26 15:58:32'),
(21, 18, 5, 'Construction of Deck', 'Need skilled worker for urgent repair. Need high-quality work. References required. Prefer someone with experience in this field.', 4, '2026-09-25', '11:27:00', 5.00, '41 Bonifacio St., Baguio', 638.00, 'completed', '2026-08-26 15:58:32'),
(22, 19, 6, 'Tile Installation', 'Looking for experienced professional. Need high-quality work. References required. Prefer someone with experience in this field.', 6, '2026-08-31', '13:39:00', 99.99, '71 Bonifacio St., Taguig', 1200.00, 'open', '2026-08-26 15:58:32'),
(23, 20, 2, 'Roof Repair', 'Need skilled worker for urgent repair. Please contact ASAP. Budget negotiable. Need high-quality work.', 2, '2026-08-27', '18:34:00', 6.00, '53 Bonifacio St., Cebu City', 3767.00, 'in_progress', '2026-08-26 15:58:32'),
(24, 20, 5, 'Furniture Assembly', 'Looking for experienced professional. Please contact ASAP. Prefer someone with experience in this field.', 5, '2026-09-20', '12:40:00', 2.00, '81 Luna St., Manila', 940.00, 'open', '2026-08-26 15:58:32'),
(25, 21, 5, 'Tile Installation', 'Need skilled worker for urgent repair. Looking for experienced professional. Please contact ASAP. References required.', 2, '2026-09-23', '17:41:00', 3.00, '49 Mabini St., Quezon City', 2790.00, 'completed', '2026-08-26 15:58:32'),
(26, 2, 3, 'Jasper\'s Electrical Units', 'I am seeking for a worker who can manage to set up my electrical linings in  my resort.', 4, '2026-09-30', '08:00:00', 99.99, 'Lambunao,Iloilo', 1200.00, 'open', '2026-09-11 07:11:19'),
(27, 2, 5, 'clarclar', 'painting murals', 12, '2026-10-30', '08:00:00', 24.00, 'lapaz, iloilo city', 11999.98, 'open', '2026-10-09 04:15:52'),
(28, 2, 3, 'Jasper electrical company', 'takod kuryente', 2, '2026-10-19', '08:00:00', 24.00, 'la paz, iloilo city', 2000.00, 'open', '2026-10-16 00:17:51');

-- --------------------------------------------------------

--
-- Table structure for table `messages`
--

CREATE TABLE `messages` (
  `id` int(11) NOT NULL,
  `sender_id` int(11) NOT NULL,
  `receiver_id` int(11) NOT NULL,
  `booking_id` int(11) DEFAULT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `sent_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `messages`
--

INSERT INTO `messages` (`id`, `sender_id`, `receiver_id`, `booking_id`, `message`, `is_read`, `sent_at`) VALUES
(1, 3, 2, NULL, 'can i ask?', 1, '2026-11-30 17:09:48'),
(2, 2, 3, NULL, 'what is it?', 1, '2026-11-30 17:10:49'),
(3, 3, 2, NULL, 'do you have any available jobs?', 1, '2026-12-01 06:25:01');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `type` enum('job_match','booking_update','message','system') NOT NULL,
  `title` varchar(100) DEFAULT NULL,
  `content` text DEFAULT NULL,
  `link` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `type`, `title`, `content`, `link`, `is_read`, `created_at`) VALUES
(1, 2, 'booking_update', 'New Worker Applied', 'A worker has applied to your job.', NULL, 1, '2026-08-19 13:39:59'),
(2, 2, 'booking_update', 'New Worker Applied', 'A worker has applied to your job: Construction', NULL, 1, '2026-08-20 02:20:24'),
(3, 6, 'system', 'Verification Approved', 'Your account has been verified. You can now receive job matches.', NULL, 0, '2026-08-21 05:22:02'),
(4, 3, 'system', 'Verification Approved', 'Your account has been verified. You can now receive job matches.', NULL, 1, '2026-08-21 05:22:03'),
(5, 3, 'system', 'Verification Approved', 'Your account has been verified. You can now receive job matches.', NULL, 1, '2026-08-21 06:40:28'),
(6, 3, 'system', 'Verification Approved', 'Your account has been verified. You can now receive job matches.', NULL, 1, '2026-08-21 06:51:14'),
(7, 3, 'system', 'Verification Approved', 'Your account has been verified. You can now receive job matches.', NULL, 1, '2026-08-21 08:01:48'),
(8, 2, 'booking_update', 'New Worker Applied', 'A worker has applied to your job.', NULL, 1, '2026-08-21 08:14:34'),
(9, 2, 'booking_update', 'New Worker Applied', 'A worker has applied to your job.', NULL, 1, '2026-08-21 08:27:02'),
(10, 2, 'booking_update', 'New Worker Applied', 'A worker has applied to your job: DODOTSWATERSTATION', NULL, 1, '2026-08-21 08:28:29'),
(11, 3, 'system', 'Verification Approved', 'Your account has been verified. You can now receive job matches.', NULL, 1, '2026-08-26 02:52:56'),
(12, 3, 'booking_update', 'Application Accepted', 'Your application for job has been accepted by the client.', NULL, 1, '2026-08-26 03:15:24'),
(13, 20, 'booking_update', 'New Worker Applied', 'A worker has applied to your job.', NULL, 0, '2026-08-26 15:59:41'),
(14, 3, 'system', 'Verification Approved', 'Your account has been verified.', NULL, 1, '2026-08-27 00:46:54'),
(15, 16, 'booking_update', 'New Worker Applied', 'A worker has applied to your job.', NULL, 0, '2026-09-11 05:23:02'),
(16, 19, 'booking_update', 'New Worker Applied', 'A worker has applied to your job.', NULL, 0, '2026-09-11 06:16:12'),
(17, 3, 'booking_update', 'Application Accepted', 'Your application for job has been accepted by the client.', NULL, 1, '2026-09-11 06:21:33'),
(18, 6, 'booking_update', 'Application Accepted', 'Your application for job has been accepted by the client.', NULL, 0, '2026-09-11 06:24:05'),
(19, 39, 'job_match', 'New Job Available: Jasper\'s Electrical Units', 'A new job matching your skills has been posted. Budget: ₱1,200.00 | Location: Lambunao,Iloilo', NULL, 0, '2026-09-11 07:11:19'),
(20, 2, 'booking_update', 'New Worker Applied', 'A worker has applied to your job.', NULL, 1, '2026-09-11 07:11:51'),
(21, 39, 'booking_update', 'Application Accepted', 'Your application for job has been accepted by the client.', NULL, 0, '2026-09-11 07:12:20'),
(22, 3, 'booking_update', 'Application Accepted', 'Your application for job has been accepted by the client.', NULL, 1, '2026-09-11 07:12:22'),
(23, 3, 'system', 'New Rating Received', 'You received a 4-star rating from a client.', NULL, 1, '2026-09-11 07:16:06'),
(24, 2, 'booking_update', 'New Worker Applied', 'A worker has applied to your job.', NULL, 1, '2026-09-11 07:20:56'),
(25, 37, 'booking_update', 'Application Declined', 'Your application for job has been declined.', NULL, 0, '2026-09-11 07:21:22'),
(26, 25, 'job_match', 'New Job Available: clarclar', 'A new job matching your skills has been posted. Budget: ₱11,999.98 | Location: lapaz, iloilo city', NULL, 0, '2026-10-09 04:15:52'),
(27, 2, 'booking_update', 'New Worker Applied', 'A worker has applied to your job.', NULL, 1, '2026-10-16 00:12:16'),
(28, 39, 'job_match', 'New Job Available: Jasper electrical company', 'A new job matching your skills has been posted. Budget: ₱2,000.00 | Location: la paz, iloilo city', NULL, 0, '2026-10-16 00:17:51'),
(29, 2, 'booking_update', 'New Worker Applied', 'A worker has applied to your job.', NULL, 1, '2026-10-16 00:18:42'),
(30, 3, 'booking_update', 'Application Accepted', 'Your application for job has been accepted by the client.', NULL, 1, '2026-10-16 00:20:20'),
(31, 3, 'system', 'Verification Approved', 'Your account has been verified.', NULL, 1, '2026-11-08 12:53:03'),
(32, 2, 'system', 'Verification Approved', 'Your account has been verified.', NULL, 1, '2026-11-08 12:59:46'),
(33, 2, 'message', 'New Message', 'You have a new message from Jasper', NULL, 1, '2026-11-30 17:09:48'),
(34, 3, 'message', 'New Message', 'You have a new message from JASPER CONLU', NULL, 1, '2026-11-30 17:10:49'),
(43, 3, 'system', 'Verification Approved', 'Your account has been verified.', NULL, 1, '2026-12-01 03:03:56'),
(44, 2, 'message', 'New Message', 'You have a new message from Jasper', NULL, 1, '2026-12-01 06:25:01'),
(55, 1, 'system', 'New report: Harassment or safety concern', 'Worker Jasper reported Luis Bautista about \"Tile Installation\".', NULL, 0, '2026-12-01 06:39:19'),
(56, 4, 'system', 'New report: Harassment or safety concern', 'Worker Jasper reported Luis Bautista about \"Tile Installation\".', NULL, 0, '2026-12-01 06:39:19'),
(75, 1, 'system', 'New report: Did not show up', 'Client JASPER CONLU reported Jasper about \"Jasper electrical company\".', 'modules/admin/complaints.php?status=open', 0, '2026-12-02 00:28:45'),
(76, 4, 'system', 'New report: Did not show up', 'Client JASPER CONLU reported Jasper about \"Jasper electrical company\".', 'modules/admin/complaints.php?status=open', 0, '2026-12-02 00:28:45'),
(77, 3, 'system', '⚠️ Warning from TrabaHanap (1st warning)', 'You were reported for \"Did not show up\" and an admin confirmed the report. Admin note: We check the messages and worker did not come. Please follow the community rules. More confirmed reports can lead to your account being suspended or deleted.', 'modules/{role}/profile.php#account-standing', 1, '2026-12-02 00:31:07'),
(78, 2, 'system', 'Your report was reviewed', 'Your report \"Did not show up – Jasper electrical company\" was confirmed and the user received a warning. Admin remarks: We check the messages and worker did not come.', 'modules/shared/report.php', 1, '2026-12-02 00:31:07'),
(79, 19, 'system', '⚠️ Warning from TrabaHanap (1st warning)', 'You were reported for \"Harassment or safety concern\" and an admin confirmed the report. Admin note: We will take action into this. Thank You! Please follow the community rules. More confirmed reports can lead to your account being suspended or deleted.', 'modules/{role}/profile.php#account-standing', 0, '2026-12-02 00:43:11'),
(80, 3, 'system', 'Your report was reviewed', 'Your report \"Harassment or safety concern – Tile Installation\" was confirmed and the user received a warning. Admin remarks: We will take action into this. Thank You!', 'modules/shared/report.php', 1, '2026-12-02 00:43:11');

-- --------------------------------------------------------

--
-- Table structure for table `phone_verifications`
--

CREATE TABLE `phone_verifications` (
  `id` int(11) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `otp_code` varchar(6) NOT NULL,
  `expires_at` datetime NOT NULL,
  `is_verified` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `phone_verifications`
--

INSERT INTO `phone_verifications` (`id`, `phone`, `otp_code`, `expires_at`, `is_verified`, `created_at`) VALUES
(1, '09302189794', '668345', '2026-11-23 01:50:55', 0, '2026-11-23 00:45:55'),
(3, '09639852917', '471334', '2026-11-30 12:01:19', 0, '2026-11-30 10:56:19'),
(6, '09569844513', '843111', '2026-12-03 18:47:47', 0, '2026-12-03 10:42:47');

-- --------------------------------------------------------

--
-- Table structure for table `ratings`
--

CREATE TABLE `ratings` (
  `id` int(11) NOT NULL,
  `booking_id` int(11) NOT NULL,
  `reviewer_id` int(11) NOT NULL,
  `reviewee_id` int(11) NOT NULL,
  `rating` int(11) DEFAULT NULL CHECK (`rating` between 1 and 5),
  `review` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `ratings`
--

INSERT INTO `ratings` (`id`, `booking_id`, `reviewer_id`, `reviewee_id`, `rating`, `review`, `created_at`) VALUES
(1, 1, 2, 3, 4, 'Hardworking man and passionate in his work', '2026-09-11 07:16:06');

-- --------------------------------------------------------

--
-- Table structure for table `service_categories`
--

CREATE TABLE `service_categories` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `service_categories`
--

INSERT INTO `service_categories` (`id`, `name`, `description`) VALUES
(1, 'Construction', 'Building, renovation'),
(2, 'Plumbing', 'Pipe repair, installation'),
(3, 'Electrical', 'Wiring, repairs'),
(4, 'Carpentry', 'Woodwork, furniture'),
(5, 'Painting', 'Interior/exterior'),
(6, 'Cleaning', 'House cleaning');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('worker','client','admin') NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `address` text DEFAULT NULL,
  `gender` varchar(20) DEFAULT NULL,
  `language` varchar(50) DEFAULT 'English',
  `is_verified` tinyint(1) DEFAULT 0,
  `verification_docs` varchar(255) DEFAULT NULL,
  `trust_score` decimal(3,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `privacy_consent_at` datetime DEFAULT NULL,
  `profile_picture` varchar(255) DEFAULT NULL,
  `otp_code` varchar(6) DEFAULT NULL,
  `otp_expires_at` datetime DEFAULT NULL,
  `is_banned` tinyint(1) NOT NULL DEFAULT 0,
  `banned_reason` varchar(255) DEFAULT NULL,
  `banned_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `email`, `password`, `role`, `full_name`, `phone`, `address`, `gender`, `language`, `is_verified`, `verification_docs`, `trust_score`, `created_at`, `privacy_consent_at`, `profile_picture`, `otp_code`, `otp_expires_at`, `is_banned`, `banned_reason`, `banned_at`) VALUES
(1, 'admin@trabahanap.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'Admin User', '09123456789', 'Iloilo City', NULL, 'English', 1, NULL, 0.00, '2026-08-19 12:40:54', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(2, 'jasper.conlu@students.isatu.edu.ph', '$2y$10$XWZZvPRqybBZTJ24GJ2Tcu.GFc4t.jBdfeykvVfHXBPu9LWlCDoFm', 'client', 'JASPER CONLU', '239120312', 'dudut', NULL, 'English', 1, 'assets/uploads/verification/client_verification_2_1794142294.jpg', 0.00, '2026-08-19 12:55:01', NULL, 'assets/uploads/profile/profile_2.jpg', NULL, NULL, 0, NULL, NULL),
(3, 'dudut@gmail.com', '$2y$10$qyEgaiJUBmNg42dbpOvgiOFMdgCZvRkBpPwqfMr47EyE/ax8sTQSS', 'worker', 'Jasper', '09123456789', 'La Paz,Iloilo City', NULL, 'English', 1, '[\"assets\\/uploads\\/verification\\/worker_verification_3_1795572086_0.png\",\"assets\\/uploads\\/verification\\/worker_verification_3_1795572086_1.png\",\"assets\\/uploads\\/verification\\/worker_verification_3_1795572086_2.png\"]', 4.00, '2026-08-19 12:58:00', NULL, 'assets/uploads/profile/profile_3.jpg', '477691', '2026-11-17 03:08:34', 0, NULL, NULL),
(4, 'AdminAko@gmail.com', '$2y$10$NJ3yAPN0IbERclqH4.DoaeSo9b5LsKkDEmkn7U37NcaDsMS8JoQvG', 'admin', 'AdminAko', '21312', 'dasd', NULL, 'English', 0, NULL, 0.00, '2026-08-19 13:00:19', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(6, 'marielgerona05@gmail.com', '$2y$10$EHRQ63sxE/0hCloC3sGxLedxYu9NOodHPDat1.6pUgVStR8cedYOq', 'worker', 'Mariel Gerona', '636384', 'hdegdsr', NULL, 'English', 1, '../../assets/uploads/Acer_Wallpaper_01_3840x2400.jpg', 0.00, '2026-08-20 02:19:50', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(7, 'john@gmail.com', '$2y$10$uZILlVWLj1mzoQQVdxsJOO4qmubzfOnG71kDPA/oN0VsL1J/VNiUe', 'worker', 'JASPER CONLU', '09552326565', 'rteyytuiytyet', NULL, 'English', 0, NULL, 0.00, '2026-08-21 08:23:13', NULL, 'assets/uploads/profile/profile_7.jpg', NULL, NULL, 0, NULL, NULL),
(11, 'jasper@gmail.com', '$2y$10$yvi0gKMgUT8xR2MP.i13M.HsHAlTnfFXFeiRV7QBW.irn6JJw3EOy', 'worker', 'Jasper', '09125645641', 'Lambunao, Iloilo', NULL, 'English', 0, NULL, 0.00, '2026-08-25 08:26:43', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(12, 'elena.aquino891@isatu.edu.ph', '$2y$10$DXND3UmssKydHQ4VigCueOCqWwciSfKeClvM98XcEOvPAkBPG7DYO', 'client', 'Elena Aquino', '09331186975', 'Dolores, Caloocan', NULL, 'English', 0, NULL, 1.30, '2026-08-26 09:56:26', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(13, 'luisa.morales941@isatu.edu.ph', '$2y$10$DXND3UmssKydHQ4VigCueOCqWwciSfKeClvM98XcEOvPAkBPG7DYO', 'client', 'Luisa Morales', '09188637598', 'Barangay 1, Manila', NULL, 'English', 0, NULL, 2.20, '2026-08-26 09:56:26', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(14, 'isabel.santos378@isatu.edu.ph', '$2y$10$DXND3UmssKydHQ4VigCueOCqWwciSfKeClvM98XcEOvPAkBPG7DYO', 'client', 'Isabel Santos', '09947669115', 'Dolores, Manila', NULL, 'English', 1, NULL, 4.90, '2026-08-26 09:56:26', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(15, 'pedro.ramos593@mail.com', '$2y$10$DXND3UmssKydHQ4VigCueOCqWwciSfKeClvM98XcEOvPAkBPG7DYO', 'client', 'Pedro Ramos', '09798862812', 'Barangay 1, Quezon City', NULL, 'English', 0, NULL, 0.20, '2026-08-26 09:56:26', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(16, 'carlos.lopez740@mail.com', '$2y$10$DXND3UmssKydHQ4VigCueOCqWwciSfKeClvM98XcEOvPAkBPG7DYO', 'client', 'Carlos Lopez', '09659833663', 'Poblacion, Iloilo City', NULL, 'English', 0, NULL, 2.60, '2026-08-26 09:56:26', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(17, 'maria.ortiz918@yahoo.com', '$2y$10$DXND3UmssKydHQ4VigCueOCqWwciSfKeClvM98XcEOvPAkBPG7DYO', 'client', 'Maria Ortiz', '09396562662', 'Dolores, Baguio', NULL, 'English', 0, NULL, 0.70, '2026-08-26 09:56:26', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(18, 'miguel.cruz621@gmail.com', '$2y$10$DXND3UmssKydHQ4VigCueOCqWwciSfKeClvM98XcEOvPAkBPG7DYO', 'client', 'Miguel Cruz', '09556855884', 'San Rafael, Caloocan', NULL, 'English', 1, NULL, 0.80, '2026-08-26 09:56:26', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(19, 'luis.bautista916@mail.com', '$2y$10$DXND3UmssKydHQ4VigCueOCqWwciSfKeClvM98XcEOvPAkBPG7DYO', 'client', 'Luis Bautista', '09765961037', 'Proper, Iloilo City', NULL, 'English', 0, NULL, 4.00, '2026-08-26 09:56:26', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(20, 'manuel.rivera507@outlook.com', '$2y$10$DXND3UmssKydHQ4VigCueOCqWwciSfKeClvM98XcEOvPAkBPG7DYO', 'client', 'Manuel Rivera', '09146272282', 'Central, Pasig', NULL, 'English', 1, NULL, 3.30, '2026-08-26 09:56:26', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(21, 'marta.aquino494@mail.com', '$2y$10$DXND3UmssKydHQ4VigCueOCqWwciSfKeClvM98XcEOvPAkBPG7DYO', 'client', 'Marta Aquino', '09396594999', 'Dolores, Manila', NULL, 'English', 0, NULL, 4.90, '2026-08-26 09:56:26', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(22, 'manuel.reyes877@isatu.edu.ph', '$2y$10$DXND3UmssKydHQ4VigCueOCqWwciSfKeClvM98XcEOvPAkBPG7DYO', 'worker', 'Manuel Reyes', '09404087055', 'Poblacion, Cebu City', NULL, 'English', 1, NULL, 3.00, '2026-08-26 09:56:26', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(23, 'luisa.martinez168@yahoo.com', '$2y$10$DXND3UmssKydHQ4VigCueOCqWwciSfKeClvM98XcEOvPAkBPG7DYO', 'worker', 'Luisa Martinez', '09399278939', 'Sto. Niño, Quezon City', NULL, 'English', 1, NULL, 4.40, '2026-08-26 09:56:26', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(24, 'javier.lopez380@mail.com', '$2y$10$DXND3UmssKydHQ4VigCueOCqWwciSfKeClvM98XcEOvPAkBPG7DYO', 'worker', 'Javier Lopez', '09702102224', 'Dasmariñas, Taguig', NULL, 'English', 0, NULL, 2.10, '2026-08-26 09:56:26', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(25, 'sofia.ramos482@outlook.com', '$2y$10$DXND3UmssKydHQ4VigCueOCqWwciSfKeClvM98XcEOvPAkBPG7DYO', 'worker', 'Sofia Ramos', '09811997720', 'San Isidro, Davao City', NULL, 'English', 1, NULL, 3.40, '2026-08-26 09:56:26', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(26, 'luis.cruz509@isatu.edu.ph', '$2y$10$DXND3UmssKydHQ4VigCueOCqWwciSfKeClvM98XcEOvPAkBPG7DYO', 'worker', 'Luis Cruz', '09371604444', 'Dolores, Davao City', NULL, 'English', 0, NULL, 3.40, '2026-08-26 09:56:26', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(27, 'luisa.lopez128@gmail.com', '$2y$10$hYQrdJHLZoIDQDZ2S.RoXeR2LkzP5RJmGfTETAA8niHVOQCWRNq0C', 'client', 'Luisa Lopez', '09491706464', 'Central, Quezon City', NULL, 'English', 0, NULL, 4.90, '2026-08-26 19:56:04', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(28, 'pedro.gomez973@mail.com', '$2y$10$hYQrdJHLZoIDQDZ2S.RoXeR2LkzP5RJmGfTETAA8niHVOQCWRNq0C', 'client', 'Pedro Gomez', '09491466538', 'San Rafael, Makati', NULL, 'English', 1, NULL, 1.70, '2026-08-26 19:56:04', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(29, 'carlos.mendoza221@isatu.edu.ph', '$2y$10$hYQrdJHLZoIDQDZ2S.RoXeR2LkzP5RJmGfTETAA8niHVOQCWRNq0C', 'client', 'Carlos Mendoza', '09886903557', 'San Rafael, Davao City', NULL, 'English', 1, NULL, 1.50, '2026-08-26 19:56:04', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(30, 'juan.torres911@yahoo.com', '$2y$10$hYQrdJHLZoIDQDZ2S.RoXeR2LkzP5RJmGfTETAA8niHVOQCWRNq0C', 'client', 'Juan Torres', '09255424180', 'San Isidro, Pasig', NULL, 'English', 0, NULL, 3.70, '2026-08-26 19:56:04', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(31, 'antonio.lopez951@isatu.edu.ph', '$2y$10$hYQrdJHLZoIDQDZ2S.RoXeR2LkzP5RJmGfTETAA8niHVOQCWRNq0C', 'client', 'Antonio Lopez', '09649309881', 'Central, Taguig', NULL, 'English', 0, NULL, 2.10, '2026-08-26 19:56:04', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(32, 'jose.villanueva545@yahoo.com', '$2y$10$hYQrdJHLZoIDQDZ2S.RoXeR2LkzP5RJmGfTETAA8niHVOQCWRNq0C', 'client', 'Jose Villanueva', '09938876891', 'Central, Davao City', NULL, 'English', 0, NULL, 0.60, '2026-08-26 19:56:04', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(33, 'rosa.ramos165@outlook.com', '$2y$10$hYQrdJHLZoIDQDZ2S.RoXeR2LkzP5RJmGfTETAA8niHVOQCWRNq0C', 'client', 'Rosa Ramos', '09577737596', 'Barangay 1, Baguio', NULL, 'English', 0, NULL, 1.10, '2026-08-26 19:56:04', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(34, 'sofia.rivera285@outlook.com', '$2y$10$hYQrdJHLZoIDQDZ2S.RoXeR2LkzP5RJmGfTETAA8niHVOQCWRNq0C', 'client', 'Sofia Rivera', '09838395372', 'Dolores, Manila', NULL, 'English', 1, NULL, 2.50, '2026-08-26 19:56:04', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(35, 'francisco.garcia853@mail.com', '$2y$10$hYQrdJHLZoIDQDZ2S.RoXeR2LkzP5RJmGfTETAA8niHVOQCWRNq0C', 'client', 'Francisco Garcia', '09688756687', 'Proper, Taguig', NULL, 'English', 1, NULL, 3.00, '2026-08-26 19:56:04', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(36, 'carlos.cruz926@mail.com', '$2y$10$hYQrdJHLZoIDQDZ2S.RoXeR2LkzP5RJmGfTETAA8niHVOQCWRNq0C', 'client', 'Carlos Cruz', '09398017931', 'San Rafael, Cebu City', NULL, 'English', 1, NULL, 1.40, '2026-08-26 19:56:04', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(37, 'sofia.aquino644@yahoo.com', '$2y$10$hYQrdJHLZoIDQDZ2S.RoXeR2LkzP5RJmGfTETAA8niHVOQCWRNq0C', 'worker', 'Sofia Aquino', '09827944118', 'Dasmariñas, Cebu City', NULL, 'English', 1, NULL, 3.30, '2026-08-26 19:56:04', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(38, 'javier.gonzales850@outlook.com', '$2y$10$hYQrdJHLZoIDQDZ2S.RoXeR2LkzP5RJmGfTETAA8niHVOQCWRNq0C', 'worker', 'Javier Gonzales', '09946233350', 'Central, Iloilo City', NULL, 'English', 1, NULL, 2.70, '2026-08-26 19:56:04', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(39, 'marta.torres790@gmail.com', '$2y$10$hYQrdJHLZoIDQDZ2S.RoXeR2LkzP5RJmGfTETAA8niHVOQCWRNq0C', 'worker', 'Marta Torres', '09138761027', 'Sto. Niño, Manila', NULL, 'English', 1, NULL, 0.90, '2026-08-26 19:56:04', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(40, 'javier.garcia554@mail.com', '$2y$10$hYQrdJHLZoIDQDZ2S.RoXeR2LkzP5RJmGfTETAA8niHVOQCWRNq0C', 'worker', 'Javier Garcia', '09593432703', 'Central, Iloilo City', NULL, 'English', 1, NULL, 2.90, '2026-08-26 19:56:04', NULL, NULL, NULL, NULL, 0, NULL, NULL),
(41, 'miguel.flores938@gmail.com', '$2y$10$hYQrdJHLZoIDQDZ2S.RoXeR2LkzP5RJmGfTETAA8niHVOQCWRNq0C', 'worker', 'Miguel Flores', '09857893530', 'Barangay 1, Caloocan', NULL, 'English', 0, NULL, 2.10, '2026-08-26 19:56:04', NULL, NULL, NULL, NULL, 0, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `worker_profiles`
--

CREATE TABLE `worker_profiles` (
  `user_id` int(11) NOT NULL,
  `skills` text DEFAULT NULL,
  `service_category_id` int(11) DEFAULT NULL,
  `years_experience` int(11) DEFAULT 0,
  `hourly_rate` decimal(10,2) DEFAULT NULL,
  `availability` text DEFAULT NULL,
  `service_area` varchar(100) DEFAULT NULL,
  `portfolio` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`portfolio`)),
  `gender` varchar(20) DEFAULT 'Rather not say',
  `language` varchar(50) DEFAULT 'English (United States)',
  `work_address` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `worker_profiles`
--

INSERT INTO `worker_profiles` (`user_id`, `skills`, `service_category_id`, `years_experience`, `hourly_rate`, `availability`, `service_area`, `portfolio`, `gender`, `language`, `work_address`) VALUES
(3, 'carpentry, communication skills,', 2, 1, 65.00, 'Monday-Saturday', 'Jaro', NULL, 'Male', 'English', NULL),
(6, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'Rather not say', 'English', NULL),
(7, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'Rather not say', 'English', NULL),
(11, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'Rather not say', 'English', NULL),
(22, 'Construction,Welding', 4, 6, 493.00, 'Mon-Fri 8am-5pm', 'San Jose, Taguig', NULL, 'Rather not say', 'English', NULL),
(23, 'Construction,Welding,Tiling', 2, 3, 579.00, 'Mon-Fri 8am-5pm', 'San Rafael, Baguio', NULL, 'Rather not say', 'English', NULL),
(24, 'Electrical,Painting,Construction,HVAC', 4, 0, 396.00, 'Mon-Fri 8am-5pm', 'San Isidro, Davao City', NULL, 'Rather not say', 'English', NULL),
(25, 'Electrical,Construction,Welding', 5, 12, 776.00, 'Mon-Fri 8am-5pm', 'San Rafael, Pasig', NULL, 'Rather not say', 'English', NULL),
(26, 'Electrical,Painting,HVAC,Tiling', 6, 5, 689.00, 'Mon-Fri 8am-5pm', 'San Rafael, Caloocan', NULL, 'Rather not say', 'English', NULL),
(37, 'Masonry,Tiling', 4, 15, 580.00, 'Mon-Fri 8am-5pm', 'Barangay 1, Iloilo City', NULL, 'Rather not say', 'English', NULL),
(38, 'Carpentry,Cleaning,Construction,Welding', 1, 14, 210.00, 'Mon-Fri 8am-5pm', 'Proper, Cebu City', NULL, 'Rather not say', 'English', NULL),
(39, 'Plumbing,Painting,Masonry,Tiling', 3, 10, 450.00, 'Mon-Fri 8am-5pm', 'Sto. Niño, Pasig', NULL, 'Rather not say', 'English', NULL),
(40, 'Electrical,Construction,Tiling', 6, 11, 744.00, 'Mon-Fri 8am-5pm', 'San Rafael, Davao City', NULL, 'Rather not say', 'English', NULL),
(41, 'Plumbing,Carpentry,Cleaning,HVAC', 5, 0, 315.00, 'Mon-Fri 8am-5pm', 'San Jose, Cebu City', NULL, 'Rather not say', 'English', NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin_logs`
--
ALTER TABLE `admin_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `admin_id` (`admin_id`);

--
-- Indexes for table `bookings`
--
ALTER TABLE `bookings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `job_id` (`job_id`),
  ADD KEY `worker_id` (`worker_id`),
  ADD KEY `client_id` (`client_id`);

--
-- Indexes for table `complaints`
--
ALTER TABLE `complaints`
  ADD PRIMARY KEY (`id`),
  ADD KEY `complainant_id` (`complainant_id`),
  ADD KEY `respondent_id` (`respondent_id`),
  ADD KEY `booking_id` (`booking_id`);

--
-- Indexes for table `job_matches`
--
ALTER TABLE `job_matches`
  ADD PRIMARY KEY (`id`),
  ADD KEY `job_id` (`job_id`),
  ADD KEY `worker_id` (`worker_id`);

--
-- Indexes for table `job_requests`
--
ALTER TABLE `job_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `client_id` (`client_id`),
  ADD KEY `category_id` (`category_id`);

--
-- Indexes for table `messages`
--
ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sender_id` (`sender_id`),
  ADD KEY `receiver_id` (`receiver_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `phone_verifications`
--
ALTER TABLE `phone_verifications`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `ratings`
--
ALTER TABLE `ratings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `booking_id` (`booking_id`),
  ADD KEY `reviewer_id` (`reviewer_id`),
  ADD KEY `reviewee_id` (`reviewee_id`);

--
-- Indexes for table `service_categories`
--
ALTER TABLE `service_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `worker_profiles`
--
ALTER TABLE `worker_profiles`
  ADD PRIMARY KEY (`user_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin_logs`
--
ALTER TABLE `admin_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `bookings`
--
ALTER TABLE `bookings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `complaints`
--
ALTER TABLE `complaints`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `job_matches`
--
ALTER TABLE `job_matches`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `job_requests`
--
ALTER TABLE `job_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=32;

--
-- AUTO_INCREMENT for table `messages`
--
ALTER TABLE `messages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=81;

--
-- AUTO_INCREMENT for table `phone_verifications`
--
ALTER TABLE `phone_verifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `ratings`
--
ALTER TABLE `ratings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `service_categories`
--
ALTER TABLE `service_categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=50;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `admin_logs`
--
ALTER TABLE `admin_logs`
  ADD CONSTRAINT `admin_logs_ibfk_1` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `bookings`
--
ALTER TABLE `bookings`
  ADD CONSTRAINT `bookings_ibfk_1` FOREIGN KEY (`job_id`) REFERENCES `job_requests` (`id`),
  ADD CONSTRAINT `bookings_ibfk_2` FOREIGN KEY (`worker_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `bookings_ibfk_3` FOREIGN KEY (`client_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `complaints`
--
ALTER TABLE `complaints`
  ADD CONSTRAINT `complaints_ibfk_1` FOREIGN KEY (`complainant_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `complaints_ibfk_2` FOREIGN KEY (`respondent_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `complaints_ibfk_3` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`);

--
-- Constraints for table `job_matches`
--
ALTER TABLE `job_matches`
  ADD CONSTRAINT `job_matches_ibfk_1` FOREIGN KEY (`job_id`) REFERENCES `job_requests` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `job_matches_ibfk_2` FOREIGN KEY (`worker_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `job_requests`
--
ALTER TABLE `job_requests`
  ADD CONSTRAINT `job_requests_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `job_requests_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `service_categories` (`id`);

--
-- Constraints for table `messages`
--
ALTER TABLE `messages`
  ADD CONSTRAINT `messages_ibfk_1` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `messages_ibfk_2` FOREIGN KEY (`receiver_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `ratings`
--
ALTER TABLE `ratings`
  ADD CONSTRAINT `ratings_ibfk_1` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`),
  ADD CONSTRAINT `ratings_ibfk_2` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `ratings_ibfk_3` FOREIGN KEY (`reviewee_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `worker_profiles`
--
ALTER TABLE `worker_profiles`
  ADD CONSTRAINT `worker_profiles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
