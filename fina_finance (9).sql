-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Feb 14, 2026 at 06:52 AM
-- Server version: 10.11.14-MariaDB-ubu2204
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `fina_finance`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin_received_proposals`
--

CREATE TABLE `admin_received_proposals` (
  `id` int(11) NOT NULL,
  `reference_id` varchar(50) NOT NULL,
  `title` varchar(255) NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `department` varchar(100) DEFAULT NULL,
  `requested_by` varchar(100) DEFAULT NULL,
  `status` varchar(50) DEFAULT 'Pending',
  `received_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

--
-- Dumping data for table `admin_received_proposals`
--

INSERT INTO `admin_received_proposals` (`id`, `reference_id`, `title`, `amount`, `department`, `requested_by`, `status`, `received_at`) VALUES
(5, 'PROP-188', 'sample3', 150000.00, 'Logistics 1', 'Admin', 'Approved', '2026-02-08 16:54:13'),
(7, 'PROP-189', 'sample4', 70000.00, 'Core 2', 'Admin', 'Approved', '2026-02-08 19:26:23'),
(8, 'PROP-190', 'Sample Feb 10', 1000.00, 'HR Payroll', 'Admin', 'Approved', '2026-02-10 16:12:54'),
(9, 'PROP-192', 'Admin2', 25000.00, 'Logistics 2', 'Admin', 'Approved', '2026-02-10 16:28:55'),
(10, 'PROP-191', 'Admin Approve', 150000.00, 'Logistics 1', 'Admin', 'Approved', '2026-02-10 16:28:58'),
(12, 'PROP-193', '434pm', 14000.00, 'Core 2', 'Admin', 'Rejected', '2026-02-10 16:34:58'),
(13, 'PROP-194', '4:38pm', 10000.00, 'HR Payroll', 'Admin', 'Rejected', '2026-02-10 16:38:25'),
(14, 'PROP-195', 'Testing 1 Feb 10', 5000.00, 'Logistics 1', 'Admin', 'Rejected', '2026-02-10 17:46:04'),
(15, 'PROP-196', 'Testing 2 Feb 10', 10000.00, 'Logistics 2', 'Admin', 'Rejected', '2026-02-10 17:46:08'),
(16, 'PROP-197', 'assets', 100000.00, 'Core 2', 'Admin', 'Approved', '2026-02-13 22:41:45');

-- --------------------------------------------------------

--
-- Table structure for table `budget_allocations`
--

CREATE TABLE `budget_allocations` (
  `id` int(11) NOT NULL,
  `budget_proposal_id` int(11) DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL,
  `fiscal_year` varchar(10) DEFAULT NULL,
  `allocated_amount` decimal(15,2) DEFAULT NULL,
  `spent_amount` decimal(15,2) DEFAULT 0.00,
  `remaining_amount` decimal(15,2) DEFAULT NULL,
  `status` enum('Active','Closed','Overbudget') DEFAULT 'Active',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `budget_proposals`
--

CREATE TABLE `budget_proposals` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `department` int(11) NOT NULL,
  `fiscal_year` varchar(20) NOT NULL,
  `submitted_by` int(11) NOT NULL,
  `status` varchar(50) DEFAULT 'Pending',
  `total_amount` decimal(15,2) DEFAULT 0.00,
  `submitted_date` datetime DEFAULT NULL,
  `approved_date` datetime DEFAULT NULL,
  `rejected_date` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `department_contact_id` int(11) DEFAULT NULL,
  `ar_contact_id` int(11) DEFAULT NULL,
  `remaining_amount` decimal(15,2) DEFAULT 0.00,
  `spent_amount` decimal(15,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `budget_proposals`
--

INSERT INTO `budget_proposals` (`id`, `title`, `department`, `fiscal_year`, `submitted_by`, `status`, `total_amount`, `submitted_date`, `approved_date`, `rejected_date`, `created_at`, `updated_at`, `department_contact_id`, `ar_contact_id`, `remaining_amount`, `spent_amount`) VALUES
(166, 'HR', 1, '2026', 10, 'Approved', 1500000.00, NULL, '2026-01-30 21:46:01', NULL, '2026-01-30 13:45:56', '2026-02-08 04:23:50', NULL, NULL, 1329082.97, 170917.03),
(167, 'Log1', 9, '2026', 10, 'Approved', 1700000.00, NULL, '2026-01-30 21:46:26', NULL, '2026-01-30 13:46:22', '2026-02-12 12:12:04', NULL, NULL, 1584499.50, 115500.50),
(168, 'Log2', 10, '2026', 10, 'Approved', 2000000.00, NULL, '2026-01-30 21:46:44', NULL, '2026-01-30 13:46:41', '2026-02-08 04:39:34', NULL, NULL, 1981999.25, 18000.75),
(169, 'Core 2', 2, '2026', 10, 'Approved', 1000000.00, NULL, '2026-02-03 19:02:22', NULL, '2026-02-03 11:02:19', '2026-02-14 06:11:23', NULL, NULL, 753000.00, 247000.00),
(188, 'sample3', 9, '2027', 10, 'Approved', 150000.00, NULL, NULL, NULL, '2026-02-08 08:52:27', '2026-02-13 07:49:14', NULL, NULL, 149947.00, 53.00),
(189, 'sample4', 2, '2027', 10, 'Rejected', 70000.00, NULL, NULL, NULL, '2026-02-08 11:26:17', '2026-02-10 08:10:46', NULL, NULL, 70000.00, 0.00),
(190, 'Sample Feb 10', 1, '2026', 10, 'Approved', 1000.00, NULL, NULL, NULL, '2026-02-10 08:12:49', '2026-02-10 08:18:35', NULL, NULL, 1000.00, 0.00),
(191, 'Admin Approve', 9, '2028', 10, 'Approved', 150000.00, NULL, NULL, NULL, '2026-02-10 08:28:24', '2026-02-13 07:46:30', NULL, NULL, 0.00, 150000.00),
(192, 'Admin2', 10, '2027', 10, 'Approved', 25000.00, NULL, NULL, NULL, '2026-02-10 08:28:46', '2026-02-10 09:44:08', NULL, NULL, 25000.00, 0.00),
(193, '434pm', 2, '2026', 10, 'Rejected', 14000.00, NULL, NULL, NULL, '2026-02-10 08:34:53', '2026-02-10 09:44:05', NULL, NULL, 14000.00, 0.00),
(194, '4:38pm', 1, '2026', 10, 'Rejected', 10000.00, NULL, NULL, NULL, '2026-02-10 08:38:22', '2026-02-10 09:43:58', NULL, NULL, 10000.00, 0.00),
(195, 'Testing 1 Feb 10', 9, '2026', 10, 'Rejected', 5000.00, NULL, NULL, NULL, '2026-02-10 09:45:44', '2026-02-10 09:46:50', NULL, NULL, 5000.00, 0.00),
(196, 'Testing 2 Feb 10', 10, '2027', 10, 'Approved', 10000.00, NULL, NULL, NULL, '2026-02-10 09:46:00', '2026-02-10 10:07:41', NULL, NULL, 10000.00, 0.00),
(197, 'assets', 2, '2028', 10, 'Forwarded', 100000.00, NULL, NULL, NULL, '2026-02-13 14:40:43', '2026-02-13 14:41:45', NULL, NULL, 100000.00, 0.00);

-- --------------------------------------------------------

--
-- Table structure for table `budget_spending`
--

CREATE TABLE `budget_spending` (
  `id` int(11) NOT NULL,
  `budget_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `amount` decimal(15,2) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `spending_date` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `business_contacts`
--

CREATE TABLE `business_contacts` (
  `id` int(11) NOT NULL,
  `contact_id` varchar(20) NOT NULL,
  `name` varchar(255) NOT NULL,
  `contact_person` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `type` enum('Vendor','Customer') NOT NULL,
  `status` enum('Active','Inactive') DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_budget_contact` tinyint(4) DEFAULT 0,
  `budget_category` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `business_contacts`
--

INSERT INTO `business_contacts` (`id`, `contact_id`, `name`, `contact_person`, `email`, `phone`, `type`, `status`, `created_at`, `updated_at`, `is_budget_contact`, `budget_category`) VALUES
(131, 'AP-001', 'BCP', 'Admin', 'bestlink@gmail.com', '09231234567', 'Vendor', 'Active', '2026-02-07 06:30:31', '2026-02-13 07:04:34', 0, NULL),
(132, 'AR-001', 'Link', 'Admin2', 'bestlink2@gmail.com', '09123545789', 'Customer', 'Active', '2026-02-07 06:44:58', '2026-02-07 06:44:58', 0, NULL),
(134, 'AP-002', 'Meralco', 'Admin', 'meralco@gmail.com', '09236145789', 'Vendor', 'Active', '2026-02-12 11:02:21', '2026-02-12 11:02:21', 0, NULL),
(135, 'AP-003', 'PLDT', 'Admin', 'pldt@gmail.com', '09231234567', 'Vendor', 'Active', '2026-02-12 11:03:25', '2026-02-12 11:03:25', 0, NULL),
(136, 'AR-003', 'Juan', 'Admin', 'juan@gmail.com', '09231234568', 'Customer', 'Active', '2026-02-12 11:04:52', '2026-02-12 11:04:52', 0, NULL),
(137, 'AR-004', 'Pedro', 'Admin', 'pedro@gmail.com', '09123456667', 'Customer', 'Active', '2026-02-12 11:05:43', '2026-02-12 11:05:43', 0, NULL),
(138, 'AP-004', 'Maynilad', 'Admin123', 'maynilad@gmail.com', '09123456667', 'Vendor', 'Active', '2026-02-13 05:05:05', '2026-02-13 05:05:05', 0, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `chart_of_accounts`
--

CREATE TABLE `chart_of_accounts` (
  `id` int(11) NOT NULL,
  `account_code` varchar(20) NOT NULL,
  `account_name` varchar(100) NOT NULL,
  `account_type` enum('Asset','Liability','Equity','Revenue','Expense') NOT NULL,
  `balance` decimal(15,2) DEFAULT 0.00,
  `status` enum('Active','Inactive') DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `account_subtype` varchar(50) DEFAULT NULL,
  `statement_type` varchar(20) NOT NULL DEFAULT 'Balance Sheet'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `chart_of_accounts`
--

INSERT INTO `chart_of_accounts` (`id`, `account_code`, `account_name`, `account_type`, `balance`, `status`, `created_at`, `account_subtype`, `statement_type`) VALUES
(34, 'CASH-001', 'Cash on Hand', 'Asset', -1477679.25, 'Active', '2026-01-24 07:44:01', NULL, 'Balance Sheet'),
(35, 'AST-002', 'Loans Receivable', 'Asset', 466000.00, 'Active', '2026-01-24 07:44:01', NULL, 'Balance Sheet'),
(36, 'AST-003', 'Office Equipment', 'Asset', 0.00, 'Active', '2026-01-24 07:44:01', NULL, 'Balance Sheet'),
(37, 'LIA-001', 'Accounts Payable', 'Liability', 0.00, 'Active', '2026-01-24 07:44:01', NULL, 'Balance Sheet'),
(38, 'LIA-002', 'Notes Payable', 'Liability', 0.00, 'Active', '2026-01-24 07:44:01', NULL, 'Balance Sheet'),
(39, 'CAP-001', 'Initial Capital', 'Equity', 100000.00, 'Active', '2026-01-24 07:44:01', NULL, 'Balance Sheet'),
(40, 'EQ-002', 'Retained Earnings', 'Equity', 0.00, 'Active', '2026-01-24 07:44:01', NULL, 'Balance Sheet'),
(41, 'REV-001', 'Interest Income', 'Revenue', 0.00, 'Active', '2026-01-24 07:44:01', NULL, 'Balance Sheet'),
(42, 'REV-002', 'Penalty Income', 'Revenue', 0.00, 'Active', '2026-01-24 07:44:01', NULL, 'Balance Sheet'),
(43, 'REV-003', 'Service Fee Income', 'Revenue', 0.00, 'Active', '2026-01-24 07:44:01', NULL, 'Balance Sheet'),
(44, 'EXP-001', 'General Expenses', 'Expense', 670554.25, 'Active', '2026-01-24 07:44:01', NULL, 'Balance Sheet'),
(45, 'EXP-002', 'Salaries and Wages', 'Expense', 441125.00, 'Active', '2026-01-24 07:44:01', NULL, 'Balance Sheet'),
(46, 'EXP-003', 'Rent Expense', 'Expense', 0.00, 'Active', '2026-01-24 07:44:01', NULL, 'Balance Sheet'),
(47, 'EXP-004', 'Utilities Expense', 'Expense', 0.00, 'Active', '2026-01-24 07:44:01', NULL, 'Balance Sheet'),
(48, 'EXP-005', 'Bad Debts Expense', 'Expense', 0.00, 'Active', '2026-01-24 07:44:01', NULL, 'Balance Sheet');

-- --------------------------------------------------------

--
-- Table structure for table `contacts`
--

CREATE TABLE `contacts` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `type` enum('Customer','Vendor') NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `status` enum('active','inactive') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`id`, `name`, `description`, `status`, `created_at`) VALUES
(1, 'HR Payroll', 'Manages employee salaries, wages, benefits, and payroll processing.', 'active', '2025-10-21 05:25:08'),
(2, 'Core 2', 'Oversees general operational expenses, utilities, rent, and office supplies.', 'active', '2025-10-21 05:25:08'),
(9, 'Logistics 1', 'Logistics Department 1', 'active', '2026-01-26 12:40:52'),
(10, 'Logistics 2', 'Logistics Department 2', 'active', '2026-01-26 12:40:52');

-- --------------------------------------------------------

--
-- Table structure for table `disbursement_requests`
--

CREATE TABLE `disbursement_requests` (
  `id` int(11) NOT NULL,
  `request_id` varchar(50) DEFAULT NULL,
  `external_reference` varchar(100) DEFAULT NULL,
  `requested_by` varchar(100) NOT NULL,
  `requested_by_name` varchar(255) DEFAULT NULL,
  `department` varchar(50) NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `description` text DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `request_details` longtext DEFAULT NULL,
  `status` enum('Pending','Approved','Rejected','Completed') DEFAULT 'Pending',
  `date_requested` date NOT NULL,
  `date_approved` date DEFAULT NULL,
  `approved_by` varchar(100) DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `budget_source` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `budget_proposal_id` int(11) DEFAULT NULL,
  `transaction_type` varchar(20) DEFAULT 'Make',
  `invoice_id` int(11) DEFAULT NULL,
  `contact_id` int(11) DEFAULT NULL,
  `payment_method` varchar(50) DEFAULT NULL,
  `budget_id` int(11) DEFAULT NULL,
  `budget_title` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `disbursement_requests`
--

INSERT INTO `disbursement_requests` (`id`, `request_id`, `external_reference`, `requested_by`, `requested_by_name`, `department`, `amount`, `description`, `remarks`, `request_details`, `status`, `date_requested`, `date_approved`, `approved_by`, `rejection_reason`, `budget_source`, `created_at`, `budget_proposal_id`, `transaction_type`, `invoice_id`, `contact_id`, `payment_method`, `budget_id`, `budget_title`) VALUES
(251, 'API-20260208-EACBD', 'DISB-LOG1-20260208-5650', '0', NULL, 'Logistics 1', 25500.50, 'API: Fleet Fuel Expenses - Batch A', 'Requested via API by: Logistics Supervisor 1', NULL, 'Approved', '2026-02-08', '2026-02-08', '10', NULL, NULL, '2026-02-08 04:31:22', 167, 'Make', NULL, NULL, NULL, NULL, NULL),
(252, 'API-20260208-79500', 'DISB-LOG2-20260208-8640', '0', NULL, 'Logistics 2', 18000.75, 'API: Vehicle Repair and Maintenance (Van 4)', 'Requested via API by: Logistics Supervisor 2', NULL, 'Approved', '2026-02-08', '2026-02-08', '10', NULL, NULL, '2026-02-08 04:31:36', 168, 'Make', NULL, NULL, NULL, NULL, NULL),
(256, 'LOG-20260209-C5C09', 'LOG2-REQ-1', '0', NULL, 'Logistics 2', 500.00, 'Imported (Logistics 2): low gas', 'API Import from Logistics 2 (Ref: 1)', '{\"source_system\":\"Logistics 2\",\"original_id\":1,\"requested_by\":\"Alice Mendoza\",\"contact\":\"091234567789\",\"api_date\":\"2026-02-09\"}', 'Pending', '2026-02-09', NULL, NULL, NULL, NULL, '2026-02-09 00:51:18', 168, 'Make', NULL, NULL, NULL, NULL, NULL),
(257, 'API-20260209-E3409', 'DISB-CORE-20260209-5127', '0', NULL, 'Core 2', 12000.00, 'API: Server Maintenance & Cloud Hosting Fees', 'Requested via API by: IT Head / Core Admin', NULL, 'Approved', '2026-02-09', '2026-02-09', '10', NULL, NULL, '2026-02-09 04:04:29', 169, 'Make', NULL, NULL, NULL, NULL, NULL),
(258, 'API-20260209-A8783', 'DISB-CORE-20260209-4847', '0', NULL, 'Core 2', 15000.00, 'API: Server Maintenance & Cloud Hosting Fees', 'Requested via API by: IT Head / Core Admin', NULL, 'Approved', '2026-02-09', '2026-02-09', '10', NULL, NULL, '2026-02-09 04:05:35', 169, 'Make', NULL, NULL, NULL, NULL, NULL),
(304, 'API-20260212-D5AE7', 'DISB-CORE-20260212-6326', '0', NULL, 'Core 2', 15000.00, 'API: Server Maintenance & Cloud Hosting Fees', 'Requested via API by: IT Head / Core Admin', NULL, 'Approved', '2026-02-12', '2026-02-12', '10', NULL, NULL, '2026-02-12 01:54:13', 169, 'Make', NULL, NULL, NULL, NULL, NULL),
(305, 'API-20260212-738AE', 'DISB-CORE-20260212-9341', '0', NULL, 'Core 2', 15000.00, 'API: Server Maintenance & Cloud Hosting Fees', 'Requested via API by: IT Head / Core Admin', NULL, 'Approved', '2026-02-12', '2026-02-12', '10', NULL, NULL, '2026-02-12 02:27:03', 169, 'Make', NULL, NULL, NULL, NULL, NULL),
(306, 'API-20260212-0D9DE', 'DISB-CORE-20260212-1818', '0', NULL, 'Core 2', 15000.00, 'API: Server Maintenance & Cloud Hosting Fees', 'Requested via API by: IT Head / Core Admin', NULL, 'Approved', '2026-02-12', '2026-02-13', '10', NULL, NULL, '2026-02-12 02:48:48', 169, 'Make', NULL, NULL, NULL, NULL, NULL),
(307, 'LOG-20260212-29A7A', 'LOG1-REQ-REQB20260212FX1DW', '0', NULL, 'Logistics 1', 2223.00, 'Imported (Logistics 1): Consolidated budget request for approved Purchase Requisitions', 'API Import from Logistics 1 (Ref: REQB20260212FX1DW)', '{\"source_system\":\"Logistics 1\",\"original_id\":\"REQB20260212FX1DW\",\"requested_by\":\"Ric Jason Altamante - Superadmin\",\"contact\":\"\",\"api_date\":\"2026-02-12\"}', 'Approved', '2026-02-12', '2026-02-12', '10', NULL, NULL, '2026-02-12 13:05:02', 191, 'Make', NULL, NULL, NULL, NULL, NULL),
(308, 'LOG-20260212-1D15F', 'LOG1-REQ-REQB20260212KLVTZJKK', '0', NULL, 'Logistics 1', 2202223.00, 'Imported (Logistics 1): Consolidated budget for: REQN20260212F0U6Z, REQN202602127RPCS, REQN20260212466FX', 'API Import from Logistics 1 (Ref: REQB20260212KLVTZJKK)', '{\"source_system\":\"Logistics 1\",\"original_id\":\"REQB20260212KLVTZJKK\",\"requested_by\":\"PSM Admin\",\"contact\":\"\",\"api_date\":\"2026-02-12\"}', 'Rejected', '2026-02-12', '2026-02-12', '10', 'insufficient', NULL, '2026-02-12 13:35:46', 191, 'Make', NULL, NULL, NULL, NULL, NULL),
(309, 'LOG-20260212-F2150', 'LOG1-REQ-REQB20260212XARCMTFC', '0', NULL, 'Logistics 1', 530.00, 'Imported (Logistics 1): Consolidated budget for: REQN20260212M8P2F', 'API Import from Logistics 1 (Ref: REQB20260212XARCMTFC)', '{\"source_system\":\"Logistics 1\",\"original_id\":\"REQB20260212XARCMTFC\",\"requested_by\":\"PSM Admin\",\"contact\":\"\",\"api_date\":\"2026-02-12\"}', 'Approved', '2026-02-12', '2026-02-12', '10', NULL, NULL, '2026-02-12 13:42:23', 191, 'Make', NULL, NULL, NULL, NULL, NULL),
(315, 'LOG-20260212-67C0C', 'LOG1-REQ-REQB202602120L3DQ6Z4', '0', NULL, 'Logistics 1', 159.00, 'Imported (Logistics 1): Consolidated budget for: REQN20260212466FX', 'API Import from Logistics 1 (Ref: REQB202602120L3DQ6Z4)', '{\"source_system\":\"Logistics 1\",\"original_id\":\"REQB202602120L3DQ6Z4\",\"requested_by\":\"PSM Admin\",\"contact\":\"\",\"api_date\":\"2026-02-12\"}', 'Approved', '2026-02-12', '2026-02-12', '10', NULL, NULL, '2026-02-12 14:14:27', 191, 'Make', NULL, NULL, NULL, NULL, NULL),
(316, 'LOG-20260212-682B8', 'LOG1-REQ-REQB2026021293QLLWKA', '0', NULL, 'Logistics 1', 2594.00, 'Imported (Logistics 1): Consolidated budget for: REQN20260212M8P2F, REQN202602127RPCS', 'API Import from Logistics 1 (Ref: REQB2026021293QLLWKA)', '{\"source_system\":\"Logistics 1\",\"original_id\":\"REQB2026021293QLLWKA\",\"requested_by\":\"PSM Admin\",\"contact\":\"\",\"api_date\":\"2026-02-12\"}', 'Approved', '2026-02-12', '2026-02-12', '10', NULL, NULL, '2026-02-12 14:14:27', 191, 'Make', NULL, NULL, NULL, NULL, NULL),
(323, 'LOG-20260212-CABE5', 'LOG1-REQ-REQB202602126KFXXHWO', '0', NULL, 'Logistics 1', 11023.00, 'Imported (Logistics 1): Consolidated budget for: REQN20260212QRVVV, REQN202602127RPCS, REQN20260212466FX', 'API Import from Logistics 1 (Ref: REQB202602126KFXXHWO)', '{\"source_system\":\"Logistics 1\",\"original_id\":\"REQB202602126KFXXHWO\",\"requested_by\":\"PSM Admin\",\"contact\":\"\",\"api_date\":\"2026-02-12\"}', 'Approved', '2026-02-12', '2026-02-12', '10', NULL, NULL, '2026-02-12 14:45:01', 191, 'Make', NULL, NULL, NULL, NULL, NULL),
(324, 'LOG-20260212-CB2F6', 'LOG1-REQ-REQB20260212LUQ7LVAQ', '0', NULL, 'Logistics 1', 159.00, 'Imported (Logistics 1): Consolidated budget for: REQN20260212466FX', 'API Import from Logistics 1 (Ref: REQB20260212LUQ7LVAQ)', '{\"source_system\":\"Logistics 1\",\"original_id\":\"REQB20260212LUQ7LVAQ\",\"requested_by\":\"PSM Admin\",\"contact\":\"\",\"api_date\":\"2026-02-12\"}', 'Approved', '2026-02-12', '2026-02-12', '10', NULL, NULL, '2026-02-12 14:45:01', 191, 'Make', NULL, NULL, NULL, NULL, NULL),
(325, 'LOG-20260212-CB8B6', 'LOG1-REQ-REQB20260212RDLLGQ8Q', '0', NULL, 'Logistics 1', 2223.00, 'Imported (Logistics 1): Consolidated budget for: REQN202602127RPCS, REQN20260212466FX', 'API Import from Logistics 1 (Ref: REQB20260212RDLLGQ8Q)', '{\"source_system\":\"Logistics 1\",\"original_id\":\"REQB20260212RDLLGQ8Q\",\"requested_by\":\"PSM Admin\",\"contact\":\"\",\"api_date\":\"2026-02-12\"}', 'Approved', '2026-02-12', '2026-02-12', '10', NULL, NULL, '2026-02-12 14:45:01', 191, 'Make', NULL, NULL, NULL, NULL, NULL),
(326, 'LOG-20260212-CC6FF', 'LOG1-REQ-REQB20260212UUHE7PNC', '0', NULL, 'Logistics 1', 159.00, 'Imported (Logistics 1): Consolidated budget for: REQN20260212466FX', 'API Import from Logistics 1 (Ref: REQB20260212UUHE7PNC)', '{\"source_system\":\"Logistics 1\",\"original_id\":\"REQB20260212UUHE7PNC\",\"requested_by\":\"PSM Admin\",\"contact\":\"\",\"api_date\":\"2026-02-12\"}', 'Approved', '2026-02-12', '2026-02-12', '10', NULL, NULL, '2026-02-12 14:45:01', 191, 'Make', NULL, NULL, NULL, NULL, NULL),
(329, 'LOG-20260212-A4EE4', 'LOG1-REQ-REQB202602126WZZIBNA', '0', NULL, 'Logistics 1', 11553.00, 'Imported (Logistics 1): Consolidated budget for: REQN20260212M8P2F, REQN20260212QRVVV, REQN202602127RPCS, REQN20260212466FX', 'API Import from Logistics 1 (Ref: REQB202602126WZZIBNA)', '{\"source_system\":\"Logistics 1\",\"original_id\":\"REQB202602126WZZIBNA\",\"requested_by\":\"PSM Admin\",\"contact\":\"\",\"api_date\":\"2026-02-12\"}', 'Approved', '2026-02-12', '2026-02-12', '10', NULL, NULL, '2026-02-12 14:53:49', 191, 'Make', NULL, NULL, NULL, NULL, NULL),
(330, 'LOG-20260212-A5EC2', 'LOG1-REQ-REQB20260212PJDFKTN6', '0', NULL, 'Logistics 1', 11553.00, 'Imported (Logistics 1): Consolidated budget for: REQN20260212M8P2F, REQN20260212QRVVV, REQN202602127RPCS, REQN20260212466FX', 'API Import from Logistics 1 (Ref: REQB20260212PJDFKTN6)', '{\"source_system\":\"Logistics 1\",\"original_id\":\"REQB20260212PJDFKTN6\",\"requested_by\":\"PSM Admin\",\"contact\":\"\",\"api_date\":\"2026-02-12\"}', 'Approved', '2026-02-12', '2026-02-12', '10', NULL, NULL, '2026-02-12 14:53:49', 191, 'Make', NULL, NULL, NULL, NULL, NULL),
(331, 'LOG-20260213-EA2F5', 'LOG1-REQ-REQB20260213ZEPTFUW7', '0', NULL, 'Logistics 1', 516.00, 'Imported (Logistics 1): Consolidated budget for: REQN202602139GZMF', 'API Import from Logistics 1 (Ref: REQB20260213ZEPTFUW7)', '{\"source_system\":\"Logistics 1\",\"original_id\":\"REQB20260213ZEPTFUW7\",\"requested_by\":\"PSM Admin\",\"contact\":\"\",\"api_date\":\"2026-02-13\"}', 'Pending', '2026-02-13', NULL, NULL, NULL, NULL, '2026-02-13 04:56:31', 191, 'Make', NULL, NULL, NULL, NULL, NULL),
(332, 'LOG-20260213-EA9C0', 'LOG1-REQ-REQB202602130CMVIS5F', '0', NULL, 'Logistics 1', 1548.00, 'Imported (Logistics 1): Consolidated budget for: REQN20260213VTPIX, REQN20260213K3DWC', 'API Import from Logistics 1 (Ref: REQB202602130CMVIS5F)', '{\"source_system\":\"Logistics 1\",\"original_id\":\"REQB202602130CMVIS5F\",\"requested_by\":\"PSM Admin\",\"contact\":\"\",\"api_date\":\"2026-02-13\"}', 'Approved', '2026-02-13', '2026-02-13', '10', NULL, NULL, '2026-02-13 04:56:31', 191, 'Make', NULL, NULL, NULL, NULL, NULL),
(333, 'API-20260213-A187D', 'DISB-CORE-20260213-4165', '0', NULL, 'Logistics 1', 53.00, 'API: Purchase Requisitions ', 'Requested via API by: Log1 Admin', NULL, 'Pending', '2026-02-13', NULL, NULL, NULL, NULL, '2026-02-13 07:45:23', 191, 'Make', NULL, NULL, NULL, NULL, NULL),
(334, 'API-20260213-24B06', 'DISB-CORE-20260213-3847', '0', NULL, 'Logistics 1', 53130.00, 'API: Purchase Requisitions ', 'Requested via API by: Log1 Admin', NULL, 'Approved', '2026-02-13', '2026-02-13', '10', NULL, NULL, '2026-02-13 07:46:19', 191, 'Make', NULL, NULL, NULL, NULL, NULL),
(335, 'API-20260213-D8484', 'DISB-CORE-20260213-1372', '0', NULL, 'Logistics 1', 53.00, 'API: Purchase Requisitions ', 'Requested via API by: Log1 Admin', NULL, 'Approved', '2026-02-13', '2026-02-13', '10', NULL, NULL, '2026-02-13 07:49:02', 188, 'Make', NULL, NULL, NULL, NULL, NULL),
(336, 'API-20260213-E41B6', 'DISB-HR-20260213-6220', '0', NULL, 'HR Payroll', 5313.00, 'API: Purchase Requisitions ', 'Requested via API by: HR Admin', NULL, 'Pending', '2026-02-13', NULL, NULL, NULL, NULL, '2026-02-13 13:46:54', 166, 'Make', NULL, NULL, NULL, NULL, NULL),
(337, 'API-20260213-0E512', 'DISB-LOG1-20260213-1254', '0', NULL, 'HR Payroll', 5313.00, 'API: Payroll', 'Requested via API by: HR Admin', NULL, 'Pending', '2026-02-13', NULL, NULL, NULL, NULL, '2026-02-13 13:52:44', 166, 'Make', NULL, NULL, NULL, NULL, NULL),
(338, 'CORE2-20260214-3538', '5', '0', NULL, 'Core 2', 10000.00, 'Loan Disbursement: Sarah Doe', 'Group Loan - awaiting approval', NULL, 'Approved', '2026-02-14', '2026-02-14', '10', NULL, NULL, '2026-02-14 00:50:08', 169, 'Make', NULL, NULL, NULL, NULL, NULL),
(339, 'CORE2-20260214-9441', '4', '0', NULL, 'Core 2', 10000.00, 'Loan Disbursement: Will Johnson', 'Group Loan disbursement', NULL, 'Pending', '2026-02-14', NULL, NULL, NULL, NULL, '2026-02-14 00:50:08', 169, 'Make', NULL, NULL, NULL, NULL, NULL),
(340, 'CORE2-20260214-2205', '1', '0', NULL, 'Core 2', 10000.00, 'Loan Disbursement: Sam Smith', 'Test disbursement', NULL, 'Pending', '2026-02-14', NULL, NULL, NULL, NULL, '2026-02-14 00:50:08', 169, 'Make', NULL, NULL, NULL, NULL, NULL),
(341, 'CORE2-20260214-1607', '2', '0', NULL, 'Core 2', 5000.00, 'Loan Disbursement: Sam Smith', 'Business Loan disbursement', NULL, 'Pending', '2026-02-14', NULL, NULL, NULL, NULL, '2026-02-14 00:50:08', 169, 'Make', NULL, NULL, NULL, NULL, NULL),
(342, 'CORE2-20260214-3022', '3', '0', NULL, 'Core 2', 5000.00, 'Loan Disbursement: Sam Smith', 'Business Loan disbursement', NULL, 'Pending', '2026-02-14', NULL, NULL, NULL, NULL, '2026-02-14 00:50:08', 169, 'Make', NULL, NULL, NULL, NULL, NULL),
(343, 'LOG-20260214-62B5D', 'LOG1-REQ-REQB20260213CIVFOBBT', '0', NULL, 'Logistics 1', 928032.00, 'Imported (Logistics 1): Consolidated budget for: REQN202602138OJEC, REQN20260213FL2MG, REQN202602136A7XD, REQN20260213WSQ4N', 'API Import from Logistics 1 (Ref: REQB20260213CIVFOBBT)', '{\"source_system\":\"Logistics 1\",\"original_id\":\"REQB20260213CIVFOBBT\",\"requested_by\":\"PSM Admin\",\"contact\":\"\",\"api_date\":\"2026-02-13\"}', 'Pending', '2026-02-14', NULL, NULL, NULL, NULL, '2026-02-14 00:55:33', 191, 'Make', NULL, NULL, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `fiscal_years`
--

CREATE TABLE `fiscal_years` (
  `id` int(11) NOT NULL,
  `fiscal_year` varchar(20) NOT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `status` enum('active','inactive') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `fiscal_years`
--

INSERT INTO `fiscal_years` (`id`, `fiscal_year`, `start_date`, `end_date`, `status`, `created_at`) VALUES
(5, '2026', '2026-01-01', '2026-12-31', 'active', '2026-01-23 07:16:00'),
(6, '2027', '2027-01-01', '2027-12-31', 'active', '2026-01-23 07:16:00'),
(7, '2028', '2028-01-01', '2028-12-31', 'active', '2026-01-23 07:16:00');

-- --------------------------------------------------------

--
-- Table structure for table `invoices`
--

CREATE TABLE `invoices` (
  `id` int(11) NOT NULL,
  `invoice_number` varchar(20) NOT NULL,
  `contact_id` varchar(20) DEFAULT NULL,
  `type` enum('Receivable','Payable') NOT NULL,
  `issue_date` date NOT NULL,
  `due_date` date NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `description` text DEFAULT NULL,
  `status` enum('Pending','Paid','Overdue','Cancelled') DEFAULT 'Pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `paid_amount` decimal(15,2) DEFAULT 0.00,
  `is_budget_allocation` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `invoices`
--

INSERT INTO `invoices` (`id`, `invoice_number`, `contact_id`, `type`, `issue_date`, `due_date`, `amount`, `description`, `status`, `created_at`, `paid_amount`, `is_budget_allocation`) VALUES
(173, 'V-INV-2026-883', '138', 'Payable', '2026-02-13', '2026-01-13', 15000.00, '', 'Paid', '2026-02-13 05:05:27', 15000.00, 0),
(174, 'V-INV-2026-544', '134', 'Payable', '2026-02-13', '2026-01-13', 12000.00, '', 'Overdue', '2026-02-13 05:31:07', 0.00, 0),
(175, 'INV-2026-165', '136', 'Receivable', '2026-02-13', '2026-02-13', 5000.00, '', 'Paid', '2026-02-13 06:01:25', 5000.00, 0),
(176, 'INV-2026-300', '132', 'Receivable', '2026-02-13', '2026-01-13', 10000.00, '', 'Paid', '2026-02-13 06:05:53', 10000.00, 0),
(177, 'INV-2026-687', '137', 'Receivable', '2026-02-13', '2026-02-13', 50000.00, '', 'Paid', '2026-02-13 07:17:24', 50000.00, 0),
(178, 'INV-2026-135', '132', 'Receivable', '2026-02-13', '2026-02-13', 150000.00, '', 'Paid', '2026-02-13 07:22:32', 150000.00, 0),
(179, 'V-INV-2026-684', '135', 'Payable', '2026-02-13', '2026-01-15', 15000.00, '', 'Overdue', '2026-02-13 07:23:37', 0.00, 0),
(180, 'INV-2026-976', '136', 'Receivable', '2026-02-13', '2026-01-15', 5000.00, '', 'Paid', '2026-02-13 07:57:55', 5000.00, 0),
(181, 'V-INV-2026-037', '138', 'Payable', '2026-02-13', '2026-01-13', 5600.00, '', 'Overdue', '2026-02-13 08:05:01', 0.00, 0),
(1000, 'INV-2026-105', '137', 'Receivable', '2026-02-14', '2026-02-13', 5000.00, '', 'Overdue', '2026-02-14 01:14:51', 0.00, 0),
(1001, 'INV-2026-035', '136', 'Receivable', '2026-02-14', '2026-02-13', 6000.00, '', 'Overdue', '2026-02-14 01:15:36', 0.00, 0),
(1002, 'INV-2026-163', '132', 'Receivable', '2026-02-14', '2026-02-13', 5000.00, '', 'Paid', '2026-02-14 01:52:47', 5000.00, 0),
(1003, 'INV-2026-632', '132', 'Receivable', '2026-02-14', '2026-03-16', 20000.00, '', 'Paid', '2026-02-14 06:49:07', 20000.00, 0);

-- --------------------------------------------------------

--
-- Table structure for table `journal_entries`
--

CREATE TABLE `journal_entries` (
  `id` int(11) NOT NULL,
  `entry_id` varchar(20) NOT NULL,
  `entry_date` date NOT NULL,
  `description` text NOT NULL,
  `status` enum('Draft','Posted') DEFAULT 'Draft',
  `created_by` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `journal_entries`
--

INSERT INTO `journal_entries` (`id`, `entry_id`, `entry_date`, `description`, `status`, `created_by`, `created_at`) VALUES
(78, 'JE-69880fd6ad0e7', '2026-02-08', 'Auto-generated: ', 'Posted', '10', '2026-02-08 04:23:50'),
(79, 'JE-698813015902a', '2026-02-08', 'Auto-generated: API: Server Maintenance & Cloud Hosting Fees', 'Posted', '10', '2026-02-08 04:37:21'),
(80, 'JE-6988134468a0a', '2026-02-08', 'Auto-generated: API: Fleet Fuel Expenses - Batch A', 'Posted', '10', '2026-02-08 04:38:28'),
(81, 'JE-6988138637b7b', '2026-02-08', 'Auto-generated: API: Vehicle Repair and Maintenance (Van 4)', 'Posted', '10', '2026-02-08 04:39:34'),
(82, 'JE-69895ce6606dc', '2026-02-09', 'Auto-generated: API: Server Maintenance & Cloud Hosting Fees', 'Posted', '10', '2026-02-09 04:04:54'),
(83, 'JE-69895d463207f', '2026-02-09', 'Auto-generated: API: Server Maintenance & Cloud Hosting Fees', 'Posted', '10', '2026-02-09 04:06:30'),
(84, 'JE-698ca74259d29', '2026-02-11', 'Auto-generated: API: Server Maintenance & Cloud Hosting Fees', 'Posted', '10', '2026-02-11 15:58:58'),
(85, 'JE-698d20d91dc7d', '2026-02-12', 'Auto-generated: API: Server Maintenance & Cloud Hosting Fees', 'Posted', '10', '2026-02-12 00:37:45'),
(86, 'JE-698d32d984961', '2026-02-12', 'Auto-generated: API: Server Maintenance & Cloud Hosting Fees', 'Posted', '10', '2026-02-12 01:54:33'),
(87, 'JE-698d3a7fa5100', '2026-02-12', 'Auto-generated: API: Server Maintenance & Cloud Hosting Fees', 'Posted', '10', '2026-02-12 02:27:11'),
(88, 'JE-698d3f97deb22', '2026-02-12', 'Auto-generated: API: Server Maintenance & Cloud Hosting Fees', 'Posted', '10', '2026-02-12 02:48:55'),
(89, 'JE-698dc3941c4d5', '2026-02-12', 'Auto-generated: Imported: testing nanamanoh', 'Posted', '10', '2026-02-12 12:12:04'),
(90, 'JE-698dd21658890', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget request for approved Purchase Requisitions', 'Posted', '10', '2026-02-12 13:13:58'),
(91, 'JE-698dd8d687301', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212M8P2F', 'Posted', '10', '2026-02-12 13:42:46'),
(92, 'JE-698dda1483ff4', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212M8P2F, REQN202602127RPCS', 'Posted', '10', '2026-02-12 13:48:04'),
(93, 'JE-698ddb782738c', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212466FX', 'Posted', '10', '2026-02-12 13:54:00'),
(94, 'JE-698ddc01372e7', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212466FX', 'Posted', '10', '2026-02-12 13:56:17'),
(95, 'JE-698ddc6e00043', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212466FX', 'Posted', '10', '2026-02-12 13:58:06'),
(96, 'JE-698ddefd9cc18', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212466FX', 'Posted', '10', '2026-02-12 14:09:01'),
(97, 'JE-698de04dd9c23', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212466FX', 'Posted', '10', '2026-02-12 14:14:37'),
(98, 'JE-698de10e129fe', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212466FX', 'Posted', '10', '2026-02-12 14:17:50'),
(99, 'JE-698de1bfa9340', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212M8P2F, REQN202602127RPCS', 'Posted', '10', '2026-02-12 14:20:47'),
(100, 'JE-698de2f151775', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212466FX', 'Posted', '10', '2026-02-12 14:25:53'),
(101, 'JE-698de4e6e5b21', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212QRVVV, REQN202602127RPCS, REQN20260212466FX', 'Posted', '10', '2026-02-12 14:34:14'),
(102, 'JE-698de58f36eda', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN202602127RPCS, REQN20260212466FX', 'Posted', '10', '2026-02-12 14:37:03'),
(103, 'JE-698de61262271', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN202602127RPCS, REQN20260212466FX', 'Posted', '10', '2026-02-12 14:39:14'),
(104, 'JE-698de6c88a7c4', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212QRVVV, REQN202602127RPCS, REQN20260212466FX', 'Posted', '10', '2026-02-12 14:42:16'),
(105, 'JE-698de776962cd', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212466FX', 'Posted', '10', '2026-02-12 14:45:10'),
(106, 'JE-698de7a0b2472', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212QRVVV, REQN202602127RPCS, REQN20260212466FX', 'Posted', '10', '2026-02-12 14:45:52'),
(107, 'JE-698de7aa62f9a', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN202602127RPCS, REQN20260212466FX', 'Posted', '10', '2026-02-12 14:46:02'),
(108, 'JE-698de7af36a49', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212466FX', 'Posted', '10', '2026-02-12 14:46:07'),
(109, 'JE-698de8831a1b9', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212M8P2F, REQN20260212QRVVV, REQN202602127RPCS, REQN20260212466FX', 'Posted', '10', '2026-02-12 14:49:39'),
(110, 'JE-698de8dec1cf8', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212M8P2F, REQN20260212QRVVV, REQN202602127RPCS, REQN20260212466FX', 'Posted', '10', '2026-02-12 14:51:10'),
(111, 'JE-698de984ca3bc', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212M8P2F, REQN20260212QRVVV, REQN202602127RPCS, REQN20260212466FX', 'Posted', '10', '2026-02-12 14:53:56'),
(112, 'JE-698de9fb8f362', '2026-02-12', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260212M8P2F, REQN20260212QRVVV, REQN202602127RPCS, REQN20260212466FX', 'Posted', '10', '2026-02-12 14:55:55'),
(113, 'JE-698eaf8a20054', '2026-02-13', 'Auto-generated: Imported (Logistics 1): Consolidated budget for: REQN20260213VTPIX, REQN20260213K3DWC', 'Posted', '10', '2026-02-13 04:58:50'),
(114, 'JE-698ed6d646b39', '2026-02-13', 'Auto-generated: API: Purchase Requisitions ', 'Posted', '10', '2026-02-13 07:46:30'),
(115, 'JE-698ed77ac4115', '2026-02-13', 'Auto-generated: API: Purchase Requisitions ', 'Posted', '10', '2026-02-13 07:49:14'),
(116, 'JE-698f2b5ebdf37', '2026-02-13', 'Auto-generated: API: Server Maintenance & Cloud Hosting Fees', 'Posted', '10', '2026-02-13 13:47:10'),
(117, 'JE-6990120bed06d', '2026-02-14', 'Auto-generated: Loan Disbursement: Sarah Doe', 'Posted', '10', '2026-02-14 06:11:23');

-- --------------------------------------------------------

--
-- Table structure for table `journal_entry_lines`
--

CREATE TABLE `journal_entry_lines` (
  `id` int(11) NOT NULL,
  `journal_entry_id` int(11) DEFAULT NULL,
  `account_id` int(11) DEFAULT NULL,
  `debit` decimal(15,2) DEFAULT 0.00,
  `credit` decimal(15,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `journal_entry_lines`
--

INSERT INTO `journal_entry_lines` (`id`, `journal_entry_id`, `account_id`, `debit`, `credit`) VALUES
(105, 78, 45, 50000.00, 0.00),
(106, 78, 34, 0.00, 50000.00),
(107, 79, 44, 120000.00, 0.00),
(108, 79, 34, 0.00, 120000.00),
(109, 80, 44, 25500.50, 0.00),
(110, 80, 34, 0.00, 25500.50),
(111, 81, 44, 18000.75, 0.00),
(112, 81, 34, 0.00, 18000.75),
(113, 82, 44, 12000.00, 0.00),
(114, 82, 34, 0.00, 12000.00),
(115, 83, 44, 15000.00, 0.00),
(116, 83, 34, 0.00, 15000.00),
(117, 84, 44, 15000.00, 0.00),
(118, 84, 34, 0.00, 15000.00),
(119, 85, 44, 15000.00, 0.00),
(120, 85, 34, 0.00, 15000.00),
(121, 86, 44, 15000.00, 0.00),
(122, 86, 34, 0.00, 15000.00),
(123, 87, 44, 15000.00, 0.00),
(124, 87, 34, 0.00, 15000.00),
(125, 88, 44, 15000.00, 0.00),
(126, 88, 34, 0.00, 15000.00),
(127, 89, 44, 90000.00, 0.00),
(128, 89, 34, 0.00, 90000.00),
(129, 90, 44, 2223.00, 0.00),
(130, 90, 34, 0.00, 2223.00),
(131, 91, 44, 530.00, 0.00),
(132, 91, 34, 0.00, 530.00),
(133, 92, 44, 2594.00, 0.00),
(134, 92, 34, 0.00, 2594.00),
(135, 93, 44, 159.00, 0.00),
(136, 93, 34, 0.00, 159.00),
(137, 94, 44, 159.00, 0.00),
(138, 94, 34, 0.00, 159.00),
(139, 95, 44, 159.00, 0.00),
(140, 95, 34, 0.00, 159.00),
(141, 96, 44, 159.00, 0.00),
(142, 96, 34, 0.00, 159.00),
(143, 97, 44, 159.00, 0.00),
(144, 97, 34, 0.00, 159.00),
(145, 98, 44, 159.00, 0.00),
(146, 98, 34, 0.00, 159.00),
(147, 99, 44, 2594.00, 0.00),
(148, 99, 34, 0.00, 2594.00),
(149, 100, 44, 159.00, 0.00),
(150, 100, 34, 0.00, 159.00),
(151, 101, 44, 11023.00, 0.00),
(152, 101, 34, 0.00, 11023.00),
(153, 102, 44, 2223.00, 0.00),
(154, 102, 34, 0.00, 2223.00),
(155, 103, 44, 2223.00, 0.00),
(156, 103, 34, 0.00, 2223.00),
(157, 104, 44, 11023.00, 0.00),
(158, 104, 34, 0.00, 11023.00),
(159, 105, 44, 159.00, 0.00),
(160, 105, 34, 0.00, 159.00),
(161, 106, 44, 11023.00, 0.00),
(162, 106, 34, 0.00, 11023.00),
(163, 107, 44, 2223.00, 0.00),
(164, 107, 34, 0.00, 2223.00),
(165, 108, 44, 159.00, 0.00),
(166, 108, 34, 0.00, 159.00),
(167, 109, 44, 11553.00, 0.00),
(168, 109, 34, 0.00, 11553.00),
(169, 110, 44, 11553.00, 0.00),
(170, 110, 34, 0.00, 11553.00),
(171, 111, 44, 11553.00, 0.00),
(172, 111, 34, 0.00, 11553.00),
(173, 112, 44, 11553.00, 0.00),
(174, 112, 34, 0.00, 11553.00),
(175, 113, 44, 1548.00, 0.00),
(176, 113, 34, 0.00, 1548.00),
(177, 114, 44, 53130.00, 0.00),
(178, 114, 34, 0.00, 53130.00),
(179, 115, 44, 53.00, 0.00),
(180, 115, 34, 0.00, 53.00),
(181, 116, 44, 15000.00, 0.00),
(182, 116, 34, 0.00, 15000.00),
(183, 117, 35, 10000.00, 0.00),
(184, 117, 34, 0.00, 10000.00);

--
-- Triggers `journal_entry_lines`
--
DELIMITER $$
CREATE TRIGGER `update_account_balance_after_journal_entry` AFTER INSERT ON `journal_entry_lines` FOR EACH ROW BEGIN
    DECLARE acct_type VARCHAR(50);

    -- 1. Alamin kung anong Account Type (Asset, Expense, etc.)
    SELECT account_type INTO acct_type FROM chart_of_accounts WHERE id = NEW.account_id;

    -- 2. Apply Accounting Equation
    -- Assets & Expenses: Debit increases (+), Credit decreases (-)
    IF acct_type IN ('Asset', 'Expense') THEN
        UPDATE chart_of_accounts 
        SET balance = balance + NEW.debit - NEW.credit
        WHERE id = NEW.account_id;
    
    -- Liabilities, Equity, & Revenue: Credit increases (+), Debit decreases (-)
    ELSE
        UPDATE chart_of_accounts 
        SET balance = balance + NEW.credit - NEW.debit
        WHERE id = NEW.account_id;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `message` text NOT NULL,
  `type` enum('info','warning','success','error') DEFAULT 'info',
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `title` varchar(255) NOT NULL DEFAULT 'Notification'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `message`, `type`, `is_read`, `created_at`, `title`) VALUES
(140, 10, 'Your budget proposal \'HR\' has been approved!', 'success', 1, '2026-01-30 13:46:01', 'Notification'),
(141, 10, 'Your budget proposal \'Log1\' has been approved!', 'success', 1, '2026-01-30 13:46:26', 'Notification'),
(142, 10, 'Your budget proposal \'Log2\' has been approved!', 'success', 1, '2026-01-30 13:46:44', 'Notification'),
(143, 10, 'Your budget proposal \'Core\' has been approved!', 'success', 1, '2026-02-03 11:02:22', 'Notification'),
(144, 10, '⚠️ There are 5 overdue invoices requiring attention.', 'info', 1, '2026-02-13 09:45:45', 'Notification'),
(145, 10, 'Receipt generated for Pedro - ₱50,000.00 (Receipt: RCP-20260213-0134)', 'info', 1, '2026-02-13 13:39:52', 'Notification'),
(146, 10, 'Receipt generated for Link - ₱150,000.00 (Receipt: RCP-20260213-0135)', 'info', 1, '2026-02-13 13:39:57', 'Notification');

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` int(11) NOT NULL,
  `payment_id` varchar(20) NOT NULL,
  `contact_id` int(11) DEFAULT NULL,
  `invoice_id` int(11) DEFAULT NULL,
  `payment_date` date NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `payment_method` enum('Cash','Check','Bank Transfer','Credit Card') NOT NULL,
  `type` enum('Receive','Make') NOT NULL,
  `status` enum('Completed','Processing','Scheduled','Cancelled') DEFAULT 'Processing',
  `reference_number` varchar(50) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`id`, `payment_id`, `contact_id`, `invoice_id`, `payment_date`, `amount`, `payment_method`, `type`, `status`, `reference_number`, `notes`, `created_at`) VALUES
(132, 'V-PMT-2026-230447', 138, 173, '2026-02-13', 15000.00, 'Check', 'Make', 'Completed', 'OR-2026-30218', '', '2026-02-13 05:07:17'),
(133, 'PMT-2026-646245', 136, 175, '2026-02-13', 5000.00, 'Bank Transfer', 'Receive', 'Completed', 'OR-2026-30219', '', '2026-02-13 06:04:18'),
(134, 'PMT-2026-049678', 137, 177, '2026-02-13', 50000.00, 'Bank Transfer', 'Receive', 'Completed', 'OR-2026-30220', '', '2026-02-13 07:17:37'),
(135, 'PMT-2026-357309', 132, 178, '2026-02-13', 150000.00, 'Bank Transfer', 'Receive', 'Completed', 'OR-2026-30221', '', '2026-02-13 07:22:51'),
(136, 'PMT-2026-282244', 132, 176, '2026-02-13', 5000.00, 'Cash', 'Receive', 'Completed', 'OR-2026-30222', '', '2026-02-13 11:14:53'),
(137, 'PMT-2026-556641', 136, 180, '2026-02-13', 5000.00, 'Credit Card', 'Receive', 'Completed', 'OR-2026-30223', '', '2026-02-13 15:46:05'),
(138, 'PMT-2026-613651', 132, 176, '2026-02-14', 5000.00, 'Cash', 'Receive', 'Completed', 'OR-2026-30224', '', '2026-02-14 01:13:39'),
(139, 'PMT-2026-277392', 132, 1002, '2026-02-14', 5000.00, 'Cash', 'Receive', 'Completed', 'OR-2026-30225', '', '2026-02-14 06:41:22'),
(140, 'PMT-2026-753968', 132, 1003, '2026-02-14', 20000.00, 'Check', 'Receive', 'Completed', 'OR-2026-30226', '', '2026-02-14 06:49:26');

-- --------------------------------------------------------

--
-- Table structure for table `payment_entries`
--

CREATE TABLE `payment_entries` (
  `id` int(11) NOT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `invoice_id` int(11) DEFAULT NULL,
  `payment_date` date NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `payment_method` enum('Cash','Check','Bank Transfer','Credit Card','Online Payment') NOT NULL,
  `reference_number` varchar(50) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `type` enum('collection','disbursement') DEFAULT 'collection',
  `status` enum('completed','processing','cancelled') DEFAULT 'completed',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payment_logs`
--

CREATE TABLE `payment_logs` (
  `id` int(11) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `amount_paid` decimal(15,2) NOT NULL,
  `payment_date` date NOT NULL,
  `payment_method` varchar(50) DEFAULT 'Cash',
  `reference_no` varchar(100) DEFAULT NULL,
  `encoded_by` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pending_disbursements`
--

CREATE TABLE `pending_disbursements` (
  `id` int(11) NOT NULL,
  `pending_id` varchar(50) DEFAULT NULL,
  `contact_id` varchar(50) DEFAULT NULL,
  `invoice_id` varchar(50) DEFAULT NULL,
  `requested_by` int(11) DEFAULT NULL,
  `requested_by_name` varchar(255) DEFAULT NULL,
  `department` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `amount` decimal(15,2) DEFAULT NULL,
  `payment_method` varchar(50) DEFAULT NULL,
  `transaction_type` varchar(20) DEFAULT 'Make',
  `status` varchar(20) DEFAULT 'Pending',
  `budget_id` int(11) DEFAULT NULL,
  `budget_title` varchar(255) DEFAULT NULL,
  `date_requested` timestamp NULL DEFAULT current_timestamp(),
  `date_approved` timestamp NULL DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `receipts`
--

CREATE TABLE `receipts` (
  `id` int(11) NOT NULL,
  `receipt_number` varchar(50) NOT NULL,
  `payment_id` int(11) NOT NULL,
  `contact_id` int(11) NOT NULL,
  `receipt_date` date NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` varchar(50) NOT NULL,
  `reference_number` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `receipts`
--

INSERT INTO `receipts` (`id`, `receipt_number`, `payment_id`, `contact_id`, `receipt_date`, `amount`, `payment_method`, `reference_number`, `notes`, `created_by`, `created_at`) VALUES
(46, 'RCP-20260213-0136', 136, 132, '2026-02-13', 5000.00, 'Cash', 'OR-2026-30222', '', 10, '2026-02-13 12:59:29'),
(47, 'RCP-20260213-0133', 133, 136, '2026-02-13', 5000.00, 'Bank Transfer', 'OR-2026-30219', '', 10, '2026-02-13 13:38:15'),
(49, 'RCP-20260213-0134', 134, 137, '2026-02-13', 50000.00, 'Bank Transfer', 'OR-2026-30220', '', 10, '2026-02-13 13:39:52'),
(50, 'RCP-20260213-0135', 135, 132, '2026-02-13', 150000.00, 'Bank Transfer', 'OR-2026-30221', '', 10, '2026-02-13 13:39:57');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `name` varchar(100) NOT NULL,
  `role` varchar(20) DEFAULT 'user',
  `email` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `name`, `role`, `email`, `created_at`) VALUES
(1, 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Ralf', 'admin', 'ralf@company.com', '2025-10-05 10:38:58'),
(2, 'user1', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'John Smith', 'user', 'john@company.com', '2025-10-05 10:38:58'),
(10, 'microfinancial25@gmail.com', '$2y$10$fWi5Z4YpLmLCLHjDs1iZKuKQ98NVan5Omit8G8IUN1XvALFfECHg2', 'Admin', 'administrator', 'microfinancial25@gmail.com', '2025-10-23 12:56:55');

-- --------------------------------------------------------

--
-- Table structure for table `user_notifications`
--

CREATE TABLE `user_notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `notification_type` varchar(50) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `message` text DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `user_notifications`
--

INSERT INTO `user_notifications` (`id`, `user_id`, `notification_type`, `title`, `message`, `is_read`, `created_at`) VALUES
(150, 10, 'success', 'Request Approved', 'Approved API-20260208-81B89.', 1, '2026-02-08 04:23:50'),
(151, 10, 'success', 'Request Approved', 'Approved API-20260208-2757F.', 1, '2026-02-08 04:37:21'),
(152, 10, 'success', 'Request Approved', 'Approved API-20260208-EACBD.', 1, '2026-02-08 04:38:28'),
(153, 10, 'success', 'Request Approved', 'Approved API-20260208-79500.', 1, '2026-02-08 04:39:34'),
(154, 10, 'warning', 'Request Rejected', 'Disbursement request API-20260208-22FB7 has been rejected.', 1, '2026-02-08 05:04:58'),
(155, 10, 'success', 'Request Approved', 'Approved API-20260209-E3409.', 1, '2026-02-09 04:04:54'),
(156, 10, 'success', 'Request Approved', 'Approved API-20260209-A8783.', 1, '2026-02-09 04:06:30'),
(157, 10, 'success', 'Request Approved', 'Approved API-20260211-B6E48.', 1, '2026-02-11 15:58:58'),
(158, 10, 'success', 'Request Approved', 'Approved API-20260212-10FB1.', 1, '2026-02-12 00:37:45'),
(159, 10, 'success', 'Request Approved', 'Approved API-20260211-E7753.', 1, '2026-02-12 01:54:33'),
(160, 10, 'success', 'Request Approved', 'Approved API-20260212-738AE.', 1, '2026-02-12 02:27:11'),
(161, 10, 'success', 'Request Approved', 'Approved API-20260212-D5AE7.', 1, '2026-02-12 02:48:55'),
(162, 10, 'success', 'Request Approved', 'Approved LOG-20260209-3CC50.', 1, '2026-02-12 12:12:04'),
(163, 10, 'success', 'Request Approved', 'Approved LOG-20260212-29A7A.', 1, '2026-02-12 13:13:58'),
(164, 10, 'warning', 'Request Rejected', 'Disbursement request LOG-20260209-3D2E4 has been rejected.', 1, '2026-02-12 13:28:49'),
(165, 10, 'warning', 'Request Rejected', 'Disbursement request LOG-20260212-1D15F has been rejected.', 1, '2026-02-12 13:39:21'),
(166, 10, 'success', 'Request Approved', 'Approved LOG-20260212-F2150.', 1, '2026-02-12 13:42:46'),
(167, 10, 'success', 'Request Approved', 'Approved LOG-20260212-5F654.', 1, '2026-02-12 13:48:04'),
(168, 10, 'success', 'Request Approved', 'Approved LOG-20260212-65573.', 1, '2026-02-12 13:54:00'),
(169, 10, 'success', 'Request Approved', 'Approved LOG-20260212-64683.', 1, '2026-02-12 13:56:17'),
(170, 10, 'success', 'Request Approved', 'Approved LOG-20260212-63692.', 1, '2026-02-12 13:58:06'),
(171, 10, 'success', 'Request Approved', 'Approved LOG-20260212-426EF.', 1, '2026-02-12 14:09:02'),
(172, 10, 'success', 'Request Approved', 'Approved LOG-20260212-69167.', 1, '2026-02-12 14:14:38'),
(173, 10, 'success', 'Request Approved', 'Approved LOG-20260212-68B3C.', 1, '2026-02-12 14:17:50'),
(174, 10, 'success', 'Request Approved', 'Approved LOG-20260212-682B8.', 1, '2026-02-12 14:20:47'),
(175, 10, 'success', 'Request Approved', 'Approved LOG-20260212-67C0C.', 1, '2026-02-12 14:25:53'),
(176, 10, 'success', 'Request Approved', 'Approved LOG-20260212-4BFE1.', 1, '2026-02-12 14:34:15'),
(177, 10, 'success', 'Request Approved', 'Approved LOG-20260212-4C6D6.', 1, '2026-02-12 14:37:03'),
(178, 10, 'success', 'Request Approved', 'Approved LOG-20260212-A3412.', 1, '2026-02-12 14:39:14'),
(179, 10, 'success', 'Request Approved', 'Approved LOG-20260212-A2C8A.', 1, '2026-02-12 14:42:16'),
(180, 10, 'success', 'Request Approved', 'Approved LOG-20260212-CC6FF.', 1, '2026-02-12 14:45:10'),
(181, 10, 'success', 'Request Approved', 'Approved LOG-20260212-CABE5.', 1, '2026-02-12 14:45:52'),
(182, 10, 'success', 'Request Approved', 'Approved LOG-20260212-CB8B6.', 1, '2026-02-12 14:46:02'),
(183, 10, 'success', 'Request Approved', 'Approved LOG-20260212-CB2F6.', 1, '2026-02-12 14:46:07'),
(184, 10, 'success', 'Request Approved', 'Approved LOG-20260212-17A9A.', 1, '2026-02-12 14:49:39'),
(185, 10, 'success', 'Request Approved', 'Approved LOG-20260212-18A2E.', 1, '2026-02-12 14:51:10'),
(186, 10, 'success', 'Request Approved', 'Approved LOG-20260212-A5EC2.', 1, '2026-02-12 14:53:56'),
(187, 10, 'success', 'Request Approved', 'Approved LOG-20260212-A4EE4.', 1, '2026-02-12 14:55:55'),
(188, 10, 'success', 'Request Approved', 'Approved LOG-20260213-EA9C0.', 1, '2026-02-13 04:58:50'),
(189, 10, 'success', 'Request Approved', 'Approved API-20260213-24B06.', 1, '2026-02-13 07:46:30'),
(190, 10, 'success', 'Request Approved', 'Approved API-20260213-D8484.', 1, '2026-02-13 07:49:14'),
(191, 10, 'success', 'Request Approved', 'Approved API-20260212-0D9DE.', 1, '2026-02-13 13:47:10'),
(192, 10, 'success', 'Request Approved', 'Approved CORE2-20260214-3538.', 1, '2026-02-14 06:11:23');

-- --------------------------------------------------------

--
-- Table structure for table `user_otps`
--

CREATE TABLE `user_otps` (
  `id` int(11) NOT NULL,
  `username` varchar(255) NOT NULL,
  `otp` varchar(6) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `workflow_approvals`
--

CREATE TABLE `workflow_approvals` (
  `id` int(11) NOT NULL,
  `proposal_id` int(11) NOT NULL,
  `approver_id` int(11) NOT NULL,
  `action` enum('Approved','Rejected') NOT NULL,
  `comments` text DEFAULT NULL,
  `approved_at` datetime DEFAULT current_timestamp(),
  `step_completed` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

--
-- Dumping data for table `workflow_approvals`
--

INSERT INTO `workflow_approvals` (`id`, `proposal_id`, `approver_id`, `action`, `comments`, `approved_at`, `step_completed`) VALUES
(39, 166, 10, 'Approved', '', '2026-01-30 21:46:01', 1),
(40, 167, 10, 'Approved', '', '2026-01-30 21:46:26', 1),
(41, 168, 10, 'Approved', '', '2026-01-30 21:46:44', 1),
(42, 169, 10, 'Approved', '', '2026-02-03 19:02:22', 1);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin_received_proposals`
--
ALTER TABLE `admin_received_proposals`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `budget_allocations`
--
ALTER TABLE `budget_allocations`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `budget_proposals`
--
ALTER TABLE `budget_proposals`
  ADD PRIMARY KEY (`id`),
  ADD KEY `submitted_by` (`submitted_by`),
  ADD KEY `department` (`department`),
  ADD KEY `ar_contact_id` (`ar_contact_id`),
  ADD KEY `idx_budget_proposals_department` (`department`,`fiscal_year`,`status`),
  ADD KEY `idx_budget_proposals_remaining` (`remaining_amount`);

--
-- Indexes for table `budget_spending`
--
ALTER TABLE `budget_spending`
  ADD PRIMARY KEY (`id`),
  ADD KEY `budget_id` (`budget_id`);

--
-- Indexes for table `business_contacts`
--
ALTER TABLE `business_contacts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `contact_id` (`contact_id`);

--
-- Indexes for table `chart_of_accounts`
--
ALTER TABLE `chart_of_accounts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `account_code` (`account_code`);

--
-- Indexes for table `contacts`
--
ALTER TABLE `contacts`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `disbursement_requests`
--
ALTER TABLE `disbursement_requests`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `request_id` (`request_id`),
  ADD KEY `idx_disbursement_requests_budget` (`budget_id`,`status`);

--
-- Indexes for table `fiscal_years`
--
ALTER TABLE `fiscal_years`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `invoices`
--
ALTER TABLE `invoices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `invoice_number` (`invoice_number`),
  ADD KEY `contact_id` (`contact_id`);

--
-- Indexes for table `journal_entries`
--
ALTER TABLE `journal_entries`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `entry_id` (`entry_id`);

--
-- Indexes for table `journal_entry_lines`
--
ALTER TABLE `journal_entry_lines`
  ADD PRIMARY KEY (`id`),
  ADD KEY `journal_entry_id` (`journal_entry_id`),
  ADD KEY `account_id` (`account_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `payment_id` (`payment_id`),
  ADD KEY `contact_id` (`contact_id`),
  ADD KEY `invoice_id` (`invoice_id`);

--
-- Indexes for table `payment_entries`
--
ALTER TABLE `payment_entries`
  ADD PRIMARY KEY (`id`),
  ADD KEY `customer_id` (`customer_id`),
  ADD KEY `invoice_id` (`invoice_id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `payment_logs`
--
ALTER TABLE `payment_logs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `pending_disbursements`
--
ALTER TABLE `pending_disbursements`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `pending_id` (`pending_id`),
  ADD KEY `requested_by` (`requested_by`),
  ADD KEY `approved_by` (`approved_by`),
  ADD KEY `budget_id` (`budget_id`);

--
-- Indexes for table `receipts`
--
ALTER TABLE `receipts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `receipt_number` (`receipt_number`),
  ADD KEY `payment_id` (`payment_id`),
  ADD KEY `contact_id` (`contact_id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `user_notifications`
--
ALTER TABLE `user_notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `user_otps`
--
ALTER TABLE `user_otps`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_username` (`username`),
  ADD KEY `idx_expires` (`expires_at`);

--
-- Indexes for table `workflow_approvals`
--
ALTER TABLE `workflow_approvals`
  ADD PRIMARY KEY (`id`),
  ADD KEY `proposal_id` (`proposal_id`),
  ADD KEY `approver_id` (`approver_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin_received_proposals`
--
ALTER TABLE `admin_received_proposals`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `budget_allocations`
--
ALTER TABLE `budget_allocations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `budget_proposals`
--
ALTER TABLE `budget_proposals`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=198;

--
-- AUTO_INCREMENT for table `budget_spending`
--
ALTER TABLE `budget_spending`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `business_contacts`
--
ALTER TABLE `business_contacts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=139;

--
-- AUTO_INCREMENT for table `chart_of_accounts`
--
ALTER TABLE `chart_of_accounts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=49;

--
-- AUTO_INCREMENT for table `contacts`
--
ALTER TABLE `contacts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `disbursement_requests`
--
ALTER TABLE `disbursement_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=344;

--
-- AUTO_INCREMENT for table `fiscal_years`
--
ALTER TABLE `fiscal_years`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `invoices`
--
ALTER TABLE `invoices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1004;

--
-- AUTO_INCREMENT for table `journal_entries`
--
ALTER TABLE `journal_entries`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=118;

--
-- AUTO_INCREMENT for table `journal_entry_lines`
--
ALTER TABLE `journal_entry_lines`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=185;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=147;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=141;

--
-- AUTO_INCREMENT for table `payment_entries`
--
ALTER TABLE `payment_entries`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `payment_logs`
--
ALTER TABLE `payment_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pending_disbursements`
--
ALTER TABLE `pending_disbursements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `receipts`
--
ALTER TABLE `receipts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=51;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `user_notifications`
--
ALTER TABLE `user_notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=193;

--
-- AUTO_INCREMENT for table `user_otps`
--
ALTER TABLE `user_otps`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=130;

--
-- AUTO_INCREMENT for table `workflow_approvals`
--
ALTER TABLE `workflow_approvals`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=43;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `budget_proposals`
--
ALTER TABLE `budget_proposals`
  ADD CONSTRAINT `budget_proposals_ibfk_1` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `budget_proposals_ibfk_2` FOREIGN KEY (`department`) REFERENCES `departments` (`id`),
  ADD CONSTRAINT `budget_proposals_ibfk_3` FOREIGN KEY (`ar_contact_id`) REFERENCES `business_contacts` (`id`);

--
-- Constraints for table `budget_spending`
--
ALTER TABLE `budget_spending`
  ADD CONSTRAINT `budget_spending_ibfk_1` FOREIGN KEY (`budget_id`) REFERENCES `budget_proposals` (`id`);

--
-- Constraints for table `disbursement_requests`
--
ALTER TABLE `disbursement_requests`
  ADD CONSTRAINT `disbursement_requests_ibfk_1` FOREIGN KEY (`budget_id`) REFERENCES `budget_proposals` (`id`),
  ADD CONSTRAINT `disbursement_requests_ibfk_2` FOREIGN KEY (`budget_id`) REFERENCES `budget_proposals` (`id`),
  ADD CONSTRAINT `disbursement_requests_ibfk_3` FOREIGN KEY (`budget_id`) REFERENCES `budget_proposals` (`id`);

--
-- Constraints for table `journal_entry_lines`
--
ALTER TABLE `journal_entry_lines`
  ADD CONSTRAINT `journal_entry_lines_ibfk_1` FOREIGN KEY (`journal_entry_id`) REFERENCES `journal_entries` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `journal_entry_lines_ibfk_2` FOREIGN KEY (`account_id`) REFERENCES `chart_of_accounts` (`id`);

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`contact_id`) REFERENCES `business_contacts` (`id`),
  ADD CONSTRAINT `payments_ibfk_2` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`);

--
-- Constraints for table `payment_entries`
--
ALTER TABLE `payment_entries`
  ADD CONSTRAINT `payment_entries_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `business_contacts` (`id`),
  ADD CONSTRAINT `payment_entries_ibfk_2` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`),
  ADD CONSTRAINT `payment_entries_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `pending_disbursements`
--
ALTER TABLE `pending_disbursements`
  ADD CONSTRAINT `pending_disbursements_ibfk_1` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `pending_disbursements_ibfk_2` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `pending_disbursements_ibfk_3` FOREIGN KEY (`budget_id`) REFERENCES `budget_proposals` (`id`);

--
-- Constraints for table `receipts`
--
ALTER TABLE `receipts`
  ADD CONSTRAINT `receipts_ibfk_1` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`),
  ADD CONSTRAINT `receipts_ibfk_2` FOREIGN KEY (`contact_id`) REFERENCES `business_contacts` (`id`),
  ADD CONSTRAINT `receipts_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `user_notifications`
--
ALTER TABLE `user_notifications`
  ADD CONSTRAINT `user_notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `workflow_approvals`
--
ALTER TABLE `workflow_approvals`
  ADD CONSTRAINT `workflow_approvals_ibfk_1` FOREIGN KEY (`proposal_id`) REFERENCES `budget_proposals` (`id`),
  ADD CONSTRAINT `workflow_approvals_ibfk_2` FOREIGN KEY (`approver_id`) REFERENCES `users` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
