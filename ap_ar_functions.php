<?php
/**
 * CENTRALIZED AP/AR FUNCTIONS
 * I-include ito sa lahat ng AP/AR pages para iwas redundancy
 */

declare(strict_types=1);

if (!function_exists('formatNumber')) {
    function formatNumber($number, $show_numbers = false): string {
        if ($show_numbers) {
            return '₱' . number_format((float)$number, 2);
        }
        return '₱ ••••••••';
    }
}

if (!function_exists('formatCount')) {
    function formatCount($count): string {
        return number_format((int)$count);
    }
}

if (!function_exists('addContactNotification')) {
    function addContactNotification($contact_name, $contact_type): void {
        if (!isset($_SESSION['ap_ar_notifications'])) {
            $_SESSION['ap_ar_notifications'] = [];
        }
        
        $notification = [
            'id' => uniqid(),
            'type' => 'contact',
            'message' => "New {$contact_type} contact added: {$contact_name}",
            'timestamp' => time(),
            'link' => 'vendors_customers.php',
            'read' => false
        ];
        
        array_unshift($_SESSION['ap_ar_notifications'], $notification);
        $_SESSION['ap_ar_notifications'] = array_slice($_SESSION['ap_ar_notifications'], 0, 10);
    }
}

if (!function_exists('addInvoiceNotification')) {
    function addInvoiceNotification($invoice_number, $invoice_type, $amount): void {
        if (!isset($_SESSION['ap_ar_notifications'])) {
            $_SESSION['ap_ar_notifications'] = [];
        }
        
        $type_display = $invoice_type === 'Receivable' ? 'Accounts Receivable' : 'Accounts Payable';
        $notification = [
            'id' => uniqid(),
            'type' => 'invoice',
            'message' => "New {$type_display} invoice created: {$invoice_number} - " . formatNumber($amount, true),
            'timestamp' => time(),
            'link' => 'invoices.php',
            'read' => false
        ];
        array_unshift($_SESSION['ap_ar_notifications'], $notification);
        $_SESSION['ap_ar_notifications'] = array_slice($_SESSION['ap_ar_notifications'], 0, 10);
    }
}

if (!function_exists('addInvoiceUpdateNotification')) {
    function addInvoiceUpdateNotification($invoice_number, $invoice_type, $status): void {
        if (!isset($_SESSION['ap_ar_notifications'])) {
            $_SESSION['ap_ar_notifications'] = [];
        }
        
        $type_display = $invoice_type === 'Receivable' ? 'Accounts Receivable' : 'Accounts Payable';
        $notification = [
            'id' => uniqid(),
            'type' => 'invoice',
            'message' => "{$type_display} invoice updated: {$invoice_number} - Status changed to {$status}",
            'timestamp' => time(),
            'link' => 'invoices.php',
            'read' => false
        ];
        array_unshift($_SESSION['ap_ar_notifications'], $notification);
        $_SESSION['ap_ar_notifications'] = array_slice($_SESSION['ap_ar_notifications'], 0, 10);
    }
}

if (!function_exists('addPaymentNotification')) {
    function addPaymentNotification($payment_id, $contact_name, $amount): void {
        if (!isset($_SESSION['ap_ar_notifications'])) {
            $_SESSION['ap_ar_notifications'] = [];
        }
        
        $notification = [
            'id' => uniqid(),
            'type' => 'payment',
            'message' => "Payment received from {$contact_name}: {$payment_id} - " . formatNumber($amount, true),
            'timestamp' => time(),
            'link' => 'payment_entry.php',
            'read' => false
        ];
        array_unshift($_SESSION['ap_ar_notifications'], $notification);
        $_SESSION['ap_ar_notifications'] = array_slice($_SESSION['ap_ar_notifications'], 0, 10);
    }
}

if (!function_exists('addPaymentMadeNotification')) {
    function addPaymentMadeNotification($payment_id, $vendor_name, $amount): void {
        if (!isset($_SESSION['ap_ar_notifications'])) {
            $_SESSION['ap_ar_notifications'] = [];
        }
        
        $notification = [
            'id' => uniqid(),
            'type' => 'payment',
            'message' => "Payment made to {$vendor_name}: {$payment_id} - " . formatNumber($amount, true),
            'timestamp' => time(),
            'link' => 'payment_entry.php',
            'read' => false
        ];
        array_unshift($_SESSION['ap_ar_notifications'], $notification);
        $_SESSION['ap_ar_notifications'] = array_slice($_SESSION['ap_ar_notifications'], 0, 10);
    }
}

if (!function_exists('getUnreadNotificationCount')) {
    function getUnreadNotificationCount(): int {
        if (!isset($_SESSION['ap_ar_notifications']) || !is_array($_SESSION['ap_ar_notifications'])) {
            return 0;
        }
        
        $unread_count = 0;
        foreach ($_SESSION['ap_ar_notifications'] as $notification) {
            if (!isset($notification['read']) || $notification['read'] === false) {
                $unread_count++;
            }
        }
        return $unread_count;
    }
}

if (!function_exists('getNotifications')) {
    function getNotifications(): array {
        return $_SESSION['ap_ar_notifications'] ?? [];
    }
}

if (!function_exists('markAllNotificationsAsRead')) {
    function markAllNotificationsAsRead(): void {
        if (!isset($_SESSION['ap_ar_notifications'])) {
            return;
        }
        
        foreach ($_SESSION['ap_ar_notifications'] as &$notification) {
            $notification['read'] = true;
        }
        unset($notification);
    }
}

if (!function_exists('loadNotificationsFromDatabase')) {
    function loadNotificationsFromDatabase(PDO $db, int $user_id): array {
        try {
            $db->query("SELECT 1 FROM user_notifications LIMIT 1");
        } catch (PDOException $e) {
            $db->exec("CREATE TABLE IF NOT EXISTS user_notifications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT,
                notification_type VARCHAR(50),
                title VARCHAR(255),
                message TEXT,
                is_read BOOLEAN DEFAULT FALSE,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            )");
        }
        
        $stmt = $db->prepare("SELECT * FROM user_notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
        $stmt->execute([$user_id]);
        $dbNotifications = $stmt->fetchAll();
        
        $notifications = [];
        foreach ($dbNotifications as $notification) {
            $notifications[] = [
                'type' => $notification['notification_type'],
                'title' => $notification['title'],
                'message' => $notification['message'],
                'time' => getTimeAgo($notification['created_at']),
                'read' => (bool)$notification['is_read'],
                'db_id' => $notification['id']
            ];
        }
        return $notifications;
    }
}

if (!function_exists('getTimeAgo')) {
    function getTimeAgo(string $datetime): string {
        $time = strtotime($datetime);
        $timeDiff = time() - $time;
        if ($timeDiff < 60) return 'Just now';
        if ($timeDiff < 3600) return floor($timeDiff / 60) . ' mins ago';
        if ($timeDiff < 86400) return floor($timeDiff / 3600) . ' hours ago';
        return floor($timeDiff / 86400) . ' days ago';
    }
}