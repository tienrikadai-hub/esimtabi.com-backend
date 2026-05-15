-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Aug 05, 2025 at 03:04 PM
-- Server version: 10.6.18-MariaDB-cll-lve-log
-- PHP Version: 8.3.23

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `wvoqzpzh_esim`
--

-- --------------------------------------------------------

--
-- Table structure for table `countries`
--

CREATE TABLE `countries` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `main_name` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `cca2` varchar(255) DEFAULT NULL,
  `cca3` varchar(255) DEFAULT NULL,
  `region` varchar(255) DEFAULT NULL,
  `subregion` varchar(255) DEFAULT NULL,
  `emoji` varchar(255) DEFAULT NULL,
  `flag_url` varchar(255) DEFAULT NULL,
  `count_search` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `countries`
--

INSERT INTO `countries` (`id`, `main_name`, `name`, `cca2`, `cca3`, `region`, `subregion`, `emoji`, `flag_url`, `count_search`, `created_at`, `updated_at`) VALUES
(1, 'Úc', 'Australia', 'AU', 'AUS', 'Oceania', 'Australia and New Zealand', '🇦🇺', 'https://flagcdn.com/w320/au.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(2, 'Áo', 'Austria', 'AT', 'AUT', 'Europe', 'Central Europe', '🇦🇹', 'https://flagcdn.com/w320/at.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(3, 'Bỉ', 'Belgium', 'BE', 'BEL', 'Europe', 'Western Europe', '🇧🇪', 'https://flagcdn.com/w320/be.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(4, 'Brazil', 'Brazil', 'BR', 'BRA', 'Americas', 'South America', '🇧🇷', 'https://flagcdn.com/w320/br.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(5, 'Bulgaria', 'Bulgaria', 'BG', 'BGR', 'Europe', 'Southeast Europe', '🇧🇬', 'https://flagcdn.com/w320/bg.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(6, 'Campuchia', 'Cambodia', 'KH', 'KHM', 'Asia', 'Southeast Asia', '🇰🇭', 'https://flagcdn.com/w320/kh.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(7, 'Canada', 'Canada', 'CA', 'CAN', 'Americas', 'North America', '🇨🇦', 'https://flagcdn.com/w320/ca.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(8, 'Chile', 'Chile', 'CL', 'CHL', 'Americas', 'South America', '🇨🇱', 'https://flagcdn.com/w320/cl.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(9, 'Trung Quốc', 'China', 'CN', 'CHN', 'Asia', 'East Asia', '🇨🇳', 'https://flagcdn.com/w320/cn.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(10, 'Colombia', 'Colombia', 'CO', 'COL', 'Americas', 'South America', '🇨🇴', 'https://flagcdn.com/w320/co.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(11, 'Costa Rica', 'Costa Rica', 'CR', 'CRI', 'Americas', 'Central America', '🇨🇷', 'https://flagcdn.com/w320/cr.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(12, 'Croatia', 'Croatia', 'HR', 'HRV', 'Europe', 'Southeast Europe', '🇭🇷', 'https://flagcdn.com/w320/hr.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(13, 'Síp', 'Cyprus', 'CY', 'CYP', 'Europe', 'Southern Europe', '🇨🇾', 'https://flagcdn.com/w320/cy.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(14, 'Séc', 'Czechia', 'CZ', 'CZE', 'Europe', 'Central Europe', '🇨🇿', 'https://flagcdn.com/w320/cz.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(15, 'Đan Mạch', 'Denmark', 'DK', 'DNK', 'Europe', 'Northern Europe', '🇩🇰', 'https://flagcdn.com/w320/dk.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(16, 'Ai Cập', 'Egypt', 'EG', 'EGY', 'Africa', 'Northern Africa', '🇪🇬', 'https://flagcdn.com/w320/eg.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(17, 'Estonia', 'Estonia', 'EE', 'EST', 'Europe', 'Northern Europe', '🇪🇪', 'https://flagcdn.com/w320/ee.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(18, 'Phần Lan', 'Finland', 'FI', 'FIN', 'Europe', 'Northern Europe', '🇫🇮', 'https://flagcdn.com/w320/fi.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(19, 'Pháp', 'France', 'FR', 'FRA', 'Europe', 'Western Europe', '🇫🇷', 'https://flagcdn.com/w320/fr.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(20, 'Đức', 'Germany', 'DE', 'DEU', 'Europe', 'Western Europe', '🇩🇪', 'https://flagcdn.com/w320/de.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(21, 'Hy Lạp', 'Greece', 'GR', 'GRC', 'Europe', 'Southern Europe', '🇬🇷', 'https://flagcdn.com/w320/gr.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(22, 'Hồng Kông', 'Hong Kong', 'HK', 'HKG', 'Asia', 'Eastern Asia', '🇭🇰', 'https://flagcdn.com/w320/hk.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(23, 'Hungary', 'Hungary', 'HU', 'HUN', 'Europe', 'Central Europe', '🇭🇺', 'https://flagcdn.com/w320/hu.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(24, 'Iceland', 'Iceland', 'IS', 'ISL', 'Europe', 'Northern Europe', '🇮🇸', 'https://flagcdn.com/w320/is.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(25, 'Ấn Độ', 'India', 'IN', 'IND', 'Asia', 'Southern Asia', '🇮🇳', 'https://flagcdn.com/w320/in.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(26, 'Indonesia', 'Indonesia', 'ID', 'IDN', 'Asia', 'Southeast Asia', '🇮🇩', 'https://flagcdn.com/w320/id.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(27, 'Ireland', 'Ireland', 'IE', 'IRL', 'Europe', 'Northern Europe', '🇮🇪', 'https://flagcdn.com/w320/ie.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(28, 'Israel', 'Israel', 'IL', 'ISR', 'Asia', 'Western Asia', '🇮🇱', 'https://flagcdn.com/w320/il.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(29, 'Ý', 'Italy', 'IT', 'ITA', 'Europe', 'Southern Europe', '🇮🇹', 'https://flagcdn.com/w320/it.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(30, 'Nhật Bản', 'Japan', 'JP', 'JPN', 'Asia', 'Eastern Asia', '🇯🇵', 'https://flagcdn.com/w320/jp.png', 30, '2025-07-26 21:51:55', '2025-08-05 00:32:34'),
(31, 'Kazakhstan', 'Kazakhstan', 'KZ', 'KAZ', 'Asia', 'Central Asia', '🇰🇿', 'https://flagcdn.com/w320/kz.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(32, 'Hàn Quốc', 'Korea', 'KR', 'KOR', 'Asia', 'Eastern Asia', '🇰🇷', 'https://flagcdn.com/w320/kr.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(33, 'Lào', 'Laos', 'LA', 'LAO', 'Asia', 'Southeast Asia', '🇱🇦', 'https://flagcdn.com/w320/la.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(34, 'Latvia', 'Latvia', 'LV', 'LVA', 'Europe', 'Northern Europe', '🇱🇻', 'https://flagcdn.com/w320/lv.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(35, 'Lithuania', 'Lithuania', 'LT', 'LTU', 'Europe', 'Northern Europe', '🇱🇹', 'https://flagcdn.com/w320/lt.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(36, 'Luxembourg', 'Luxembourg', 'LU', 'LUX', 'Europe', 'Western Europe', '🇱🇺', 'https://flagcdn.com/w320/lu.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(37, 'Macau', 'Macau', 'MO', 'MAC', 'Asia', 'Eastern Asia', '🇲🇴', 'https://flagcdn.com/w320/mo.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(38, 'Malaysia', 'Malaysia', 'MY', 'MYS', 'Asia', 'Southeast Asia', '🇲🇾', 'https://flagcdn.com/w320/my.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(39, 'Malta', 'Malta', 'MT', 'MLT', 'Europe', 'Southern Europe', '🇲🇹', 'https://flagcdn.com/w320/mt.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(40, 'Mexico', 'Mexico', 'MX', 'MEX', 'Americas', 'North America', '🇲🇽', 'https://flagcdn.com/w320/mx.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(41, 'Mông Cổ', 'Mongolia', 'MN', 'MNG', 'Asia', 'Eastern Asia', '🇲🇳', 'https://flagcdn.com/w320/mn.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(42, 'Myanmar', 'Myanmar', 'MM', 'MMR', 'Asia', 'Southeast Asia', '🇲🇲', 'https://flagcdn.com/w320/mm.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(43, 'Nepal', 'Nepal', 'NP', 'NPL', 'Asia', 'Southern Asia', '🇳🇵', 'https://flagcdn.com/w320/np.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(44, 'Hà Lan', 'Netherlands', 'NL', 'NLD', 'Europe', 'Western Europe', '🇳🇱', 'https://flagcdn.com/w320/nl.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(45, 'New Zealand', 'New Zealand', 'NZ', 'NZL', 'Oceania', 'Australia and New Zealand', '🇳🇿', 'https://flagcdn.com/w320/nz.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(46, 'Na Uy', 'Norway', 'NO', 'NOR', 'Europe', 'Northern Europe', '🇳🇴', 'https://flagcdn.com/w320/no.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(47, 'Pakistan', 'Pakistan', 'PK', 'PAK', 'Asia', 'Southern Asia', '🇵🇰', 'https://flagcdn.com/w320/pk.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(48, 'Peru', 'Peru', 'PE', 'PER', 'Americas', 'South America', '🇵🇪', 'https://flagcdn.com/w320/pe.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(49, 'Philippines', 'Philippines', 'PH', 'PHL', 'Asia', 'Southeast Asia', '🇵🇭', 'https://flagcdn.com/w320/ph.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(50, 'Ba Lan', 'Poland', 'PL', 'POL', 'Europe', 'Central Europe', '🇵🇱', 'https://flagcdn.com/w320/pl.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(51, 'Bồ Đào Nha', 'Portugal', 'PT', 'PRT', 'Europe', 'Southern Europe', '🇵🇹', 'https://flagcdn.com/w320/pt.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(52, 'Romania', 'Romania', 'RO', 'ROU', 'Europe', 'Southeast Europe', '🇷🇴', 'https://flagcdn.com/w320/ro.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(53, 'Nga', 'Russia', 'RU', 'RUS', 'Europe', 'Eastern Europe', '🇷🇺', 'https://flagcdn.com/w320/ru.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(54, 'Ả Rập Saudi', 'Saudi Arabia', 'SA', 'SAU', 'Asia', 'Western Asia', '🇸🇦', 'https://flagcdn.com/w320/sa.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(55, 'Serbia', 'Serbia', 'RS', 'SRB', 'Europe', 'Southeast Europe', '🇷🇸', 'https://flagcdn.com/w320/rs.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(56, 'Singapore', 'Singapore', 'SG', 'SGP', 'Asia', 'Southeast Asia', '🇸🇬', 'https://flagcdn.com/w320/sg.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(57, 'Slovakia', 'Slovakia', 'SK', 'SVK', 'Europe', 'Central Europe', '🇸🇰', 'https://flagcdn.com/w320/sk.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(58, 'Slovenia', 'Slovenia', 'SI', 'SVN', 'Europe', 'Central Europe', '🇸🇮', 'https://flagcdn.com/w320/si.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(59, 'Tây Ban Nha', 'Spain', 'ES', 'ESP', 'Europe', 'Southern Europe', '🇪🇸', 'https://flagcdn.com/w320/es.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(60, 'Sri Lanka', 'Sri Lanka', 'LK', 'LKA', 'Asia', 'Southern Asia', '🇱🇰', 'https://flagcdn.com/w320/lk.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(61, 'Thụy Điển', 'Sweden', 'SE', 'SWE', 'Europe', 'Northern Europe', '🇸🇪', 'https://flagcdn.com/w320/se.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(62, 'Thụy Sĩ', 'Switzerland', 'CH', 'CHE', 'Europe', 'Western Europe', '🇨🇭', 'https://flagcdn.com/w320/ch.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(63, 'Đài Loan', 'Taiwan', 'TW', 'TWN', 'Asia', 'Eastern Asia', '🇹🇼', 'https://flagcdn.com/w320/tw.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(64, 'Thái Lan', 'Thailand', 'TH', 'THA', 'Asia', 'Southeast Asia', '🇹🇭', 'https://flagcdn.com/w320/th.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(65, 'Thổ Nhĩ Kỳ', 'Turkey', 'TR', 'TUR', 'Asia', 'Western Asia', '🇹🇷', 'https://flagcdn.com/w320/tr.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(66, 'Ukraine', 'Ukraine', 'UA', 'UKR', 'Europe', 'Eastern Europe', '🇺🇦', 'https://flagcdn.com/w320/ua.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(67, 'Các Tiểu Vương quốc Ả Rập Thống nhất', 'United Arab Emirates', 'AE', 'ARE', 'Asia', 'Western Asia', '🇦🇪', 'https://flagcdn.com/w320/ae.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(68, 'Vương quốc Anh', 'United Kingdom', 'GB', 'GBR', 'Europe', 'Northern Europe', '🇬🇧', 'https://flagcdn.com/w320/gb.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(69, 'Hoa Kỳ', 'United States', 'US', 'USA', 'Americas', 'North America', '🇺🇸', 'https://flagcdn.com/w320/us.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(70, 'Việt Nam', 'Vietnam', 'VN', 'VNM', 'Asia', 'Southeast Asia', '🇻🇳', 'https://flagcdn.com/w320/vn.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(71, 'Afghanistan', 'Afghanistan', 'AF', 'AFG', 'Asia', 'Southern Asia', '🇦🇫', 'https://flagcdn.com/w320/af.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(72, 'Albania', 'Albania', 'AL', 'ALB', 'Europe', 'Southeast Europe', '🇦🇱', 'https://flagcdn.com/w320/al.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(73, 'Algeria', 'Algeria', 'DZ', 'DZA', 'Africa', 'Northern Africa', '🇩🇿', 'https://flagcdn.com/w320/dz.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(74, 'Andorra', 'Andorra', 'AD', 'AND', 'Europe', 'Southern Europe', '🇦🇩', 'https://flagcdn.com/w320/ad.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(75, 'Angola', 'Angola', 'AO', 'AGO', 'Africa', 'Middle Africa', '🇦🇴', 'https://flagcdn.com/w320/ao.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(76, 'Argentina', 'Argentina', 'AR', 'ARG', 'Americas', 'South America', '🇦🇷', 'https://flagcdn.com/w320/ar.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(77, 'Armenia', 'Armenia', 'AM', 'ARM', 'Asia', 'Western Asia', '🇦🇲', 'https://flagcdn.com/w320/am.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(78, 'Azerbaijan', 'Azerbaijan', 'AZ', 'AZE', 'Asia', 'Western Asia', '🇦🇿', 'https://flagcdn.com/w320/az.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(79, 'Bahamas', 'Bahamas', 'BS', 'BHS', 'Americas', 'Caribbean', '🇧🇸', 'https://flagcdn.com/w320/bs.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(80, 'Bahrain', 'Bahrain', 'BH', 'BHR', 'Asia', 'Western Asia', '🇧🇭', 'https://flagcdn.com/w320/bh.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(81, 'Bangladesh', 'Bangladesh', 'BD', 'BGD', 'Asia', 'Southern Asia', '🇧🇩', 'https://flagcdn.com/w320/bd.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(82, 'Barbados', 'Barbados', 'BB', 'BRB', 'Americas', 'Caribbean', '🇧🇧', 'https://flagcdn.com/w320/bb.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(83, 'Belarus', 'Belarus', 'BY', 'BLR', 'Europe', 'Eastern Europe', '🇧🇾', 'https://flagcdn.com/w320/by.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(84, 'Belize', 'Belize', 'BZ', 'BLZ', 'Americas', 'Central America', '🇧🇿', 'https://flagcdn.com/w320/bz.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(85, 'Benin', 'Benin', 'BJ', 'BEN', 'Africa', 'Western Africa', '🇧🇯', 'https://flagcdn.com/w320/bj.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(86, 'Bhutan', 'Bhutan', 'BT', 'BTN', 'Asia', 'Southern Asia', '🇧🇹', 'https://flagcdn.com/w320/bt.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(87, 'Bolivia', 'Bolivia', 'BO', 'BOL', 'Americas', 'South America', '🇧🇴', 'https://flagcdn.com/w320/bo.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(88, 'Bosnia và Herzegovina', 'Bosnia and Herzegovina', 'BA', 'BIH', 'Europe', 'Southeast Europe', '🇧🇦', 'https://flagcdn.com/w320/ba.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(89, 'Botswana', 'Botswana', 'BW', 'BWA', 'Africa', 'Southern Africa', '🇧🇼', 'https://flagcdn.com/w320/bw.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(90, 'Brunei', 'Brunei', 'BN', 'BRN', 'Asia', 'Southeast Asia', '🇧🇳', 'https://flagcdn.com/w320/bn.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(91, 'Burkina Faso', 'Burkina Faso', 'BF', 'BFA', 'Africa', 'Western Africa', '🇧🇫', 'https://flagcdn.com/w320/bf.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(92, 'Burundi', 'Burundi', 'BI', 'BDI', 'Africa', 'Eastern Africa', '🇧🇮', 'https://flagcdn.com/w320/bi.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(93, 'Cabo Verde', 'Cabo Verde', 'CV', 'CPV', 'Africa', 'Western Africa', '🇨🇻', 'https://flagcdn.com/w320/cv.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(94, 'Cameroon', 'Cameroon', 'CM', 'CMR', 'Africa', 'Middle Africa', '🇨🇲', 'https://flagcdn.com/w320/cm.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(95, 'Cộng hòa Trung Phi', 'Central African Republic', 'CF', 'CAF', 'Africa', 'Middle Africa', '🇨🇫', 'https://flagcdn.com/w320/cf.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(96, 'Chad', 'Chad', 'TD', 'TCD', 'Africa', 'Middle Africa', '🇹🇩', 'https://flagcdn.com/w320/td.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(97, 'Comoros', 'Comoros', 'KM', 'COM', 'Africa', 'Eastern Africa', '🇰🇲', 'https://flagcdn.com/w320/km.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(98, 'Congo', 'Congo', 'CG', 'COG', 'Africa', 'Middle Africa', '🇨🇬', 'https://flagcdn.com/w320/cg.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(99, 'Cộng hòa Dân chủ Congo', 'Democratic Republic of the Congo', 'CD', 'COD', 'Africa', 'Middle Africa', '🇨🇩', 'https://flagcdn.com/w320/cd.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(100, 'Cuba', 'Cuba', 'CU', 'CUB', 'Americas', 'Caribbean', '🇨🇺', 'https://flagcdn.com/w320/cu.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(101, 'Djibouti', 'Djibouti', 'DJ', 'DJI', 'Africa', 'Eastern Africa', '🇩🇯', 'https://flagcdn.com/w320/dj.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(102, 'Dominica', 'Dominica', 'DM', 'DMA', 'Americas', 'Caribbean', '🇩🇲', 'https://flagcdn.com/w320/dm.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(103, 'Cộng hòa Dominica', 'Dominican Republic', 'DO', 'DOM', 'Americas', 'Caribbean', '🇩🇴', 'https://flagcdn.com/w320/do.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(104, 'Ecuador', 'Ecuador', 'EC', 'ECU', 'Americas', 'South America', '🇪🇨', 'https://flagcdn.com/w320/ec.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(105, 'El Salvador', 'El Salvador', 'SV', 'SLV', 'Americas', 'Central America', '🇸🇻', 'https://flagcdn.com/w320/sv.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(106, 'Guinea Xích Đạo', 'Equatorial Guinea', 'GQ', 'GNQ', 'Africa', 'Middle Africa', '🇬🇶', 'https://flagcdn.com/w320/gq.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(107, 'Eritrea', 'Eritrea', 'ER', 'ERI', 'Africa', 'Eastern Africa', '🇪🇷', 'https://flagcdn.com/w320/er.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(108, 'Ethiopia', 'Ethiopia', 'ET', 'ETH', 'Africa', 'Eastern Africa', '🇪🇹', 'https://flagcdn.com/w320/et.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(109, 'Fiji', 'Fiji', 'FJ', 'FJI', 'Oceania', 'Melanesia', '🇫🇯', 'https://flagcdn.com/w320/fj.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(110, 'Gabon', 'Gabon', 'GA', 'GAB', 'Africa', 'Middle Africa', '🇬🇦', 'https://flagcdn.com/w320/ga.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(111, 'Gambia', 'Gambia', 'GM', 'GMB', 'Africa', 'Western Africa', '🇬🇲', 'https://flagcdn.com/w320/gm.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(112, 'Georgia', 'Georgia', 'GE', 'GEO', 'Asia', 'Western Asia', '🇬🇪', 'https://flagcdn.com/w320/ge.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(113, 'Ghana', 'Ghana', 'GH', 'GHA', 'Africa', 'Western Africa', '🇬🇭', 'https://flagcdn.com/w320/gh.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(114, 'Grenada', 'Grenada', 'GD', 'GRD', 'Americas', 'Caribbean', '🇬🇩', 'https://flagcdn.com/w320/gd.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(115, 'Guatemala', 'Guatemala', 'GT', 'GTM', 'Americas', 'Central America', '🇬🇹', 'https://flagcdn.com/w320/gt.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(116, 'Guinea', 'Guinea', 'GN', 'GIN', 'Africa', 'Western Africa', '🇬🇳', 'https://flagcdn.com/w320/gn.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(117, 'Guinea-Bissau', 'Guinea-Bissau', 'GW', 'GNB', 'Africa', 'Western Africa', '🇬🇼', 'https://flagcdn.com/w320/gw.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(118, 'Guyana', 'Guyana', 'GY', 'GUY', 'Americas', 'South America', '🇬🇾', 'https://flagcdn.com/w320/gy.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(119, 'Haiti', 'Haiti', 'HT', 'HTI', 'Americas', 'Caribbean', '🇭🇹', 'https://flagcdn.com/w320/ht.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55'),
(120, 'Honduras', 'Honduras', 'HN', 'HND', 'Americas', 'Central America', '🇭🇳', 'https://flagcdn.com/w320/hn.png', 0, '2025-07-26 21:51:55', '2025-07-26 21:51:55');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `countries`
--
ALTER TABLE `countries`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `countries`
--
ALTER TABLE `countries`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=121;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;