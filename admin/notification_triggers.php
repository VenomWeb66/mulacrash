<?php
// Fix the path - use dirname to go up one level
require_once dirname(__DIR__) . '/admin/notifications_helper.php';

class NotificationTriggers {
    
    /**
     * Trigger for new user registration
     */
    public static function userRegistered($user_id, $username, $phone) {
        return AdminNotifications::create(
            'new_user',
            'New User Registered',
            "User $username ($phone) has joined MulaCrush",
            $user_id,
            $user_id
        );
    }
    
    /**
     * Trigger for new referral
     */
    public static function referralCreated($referrer_id, $referred_id, $referred_name, $referrer_name) {
        return AdminNotifications::create(
            'new_referral',
            'New Referral Registered',
            "User $referred_name was referred by $referrer_name",
            $referrer_id,
            $referred_id
        );
    }
    
    /**
     * Trigger for referral qualification
     */
    public static function referralQualified($referrer_id, $referred_id, $referred_name, $deposit_amount) {
        return AdminNotifications::create(
            'referral_qualified',
            'Referral Qualified for Bonus',
            "$referred_name deposited KES $deposit_amount - qualifies for KES 300 referral bonus",
            $referrer_id,
            $referred_id,
            300.00
        );
    }
    
    /**
     * Trigger for referral bonus paid
     */
    public static function referralBonusPaid($user_id, $username, $amount) {
        return AdminNotifications::create(
            'referral_paid',
            'Referral Bonus Paid',
            "KES $amount referral bonus credited to $username",
            $user_id,
            null,
            $amount
        );
    }
    
    /**
     * Trigger for new deposit
     */
    public static function newDeposit($user_id, $username, $amount, $status, $promo_code = null) {
        $promo_text = $promo_code ? " with promo code $promo_code" : "";
        return AdminNotifications::create(
            'new_deposit',
            "Deposit " . strtoupper($status),
            "$username deposited KES $amount$promo_text",
            $user_id,
            null,
            $amount
        );
    }
    
    /**
     * Trigger for withdrawal request
     */
    public static function withdrawalRequest($user_id, $username, $amount, $phone) {
        return AdminNotifications::create(
            'withdrawal_request',
            'New Withdrawal Request',
            "$username requested KES $amount to $phone",
            $user_id,
            null,
            $amount
        );
    }
    
    /**
     * Trigger for withdrawal processed
     */
    public static function withdrawalProcessed($user_id, $username, $amount, $status) {
        return AdminNotifications::create(
            'withdrawal_processed',
            "Withdrawal " . strtoupper($status),
            "$username's withdrawal of KES $amount was $status",
            $user_id,
            null,
            $amount
        );
    }
    
    /**
     * Trigger for big bet
     */
    public static function bigBet($user_id, $username, $amount) {
        if ($amount >= 1000) {
            return AdminNotifications::create(
                'big_bet',
                'Large Bet Placed',
                "$username placed a bet of KES $amount",
                $user_id,
                null,
                $amount
            );
        }
        return false;
    }
    
    /**
     * Trigger for big win
     */
    public static function bigWin($user_id, $username, $amount, $multiplier) {
        if ($amount >= 5000) {
            return AdminNotifications::create(
                'big_win',
                'Big Win!',
                "$username won KES $amount at {$multiplier}x",
                $user_id,
                null,
                $amount
            );
        }
        return false;
    }
}