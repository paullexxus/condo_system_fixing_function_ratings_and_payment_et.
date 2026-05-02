<?php
/**
 * AI Engine for Host Messaging
 * Designed to be provider-agnostic so it can easily be swapped with OpenAI or other LLMs later.
 */

interface AIEngineProvider {
    /**
     * Analyze a message and return suggestions based on context.
     * @param string $message The guest's message
     * @param array $context Contextual data (unit rules, check-in times, etc.)
     * @return array Array of suggested reply strings
     */
    public function generateSuggestions($message, $context);

    /**
     * Detect if a message contains urgent matters.
     * @param string $message
     * @return array ['is_urgent' => bool, 'reason' => string|null]
     */
    public function detectUrgency($message);
}

class LocalNLPEngine implements AIEngineProvider {
    
    // Simple in-memory cache for the current request
    private static $cache = [];

    // Define intents with keywords and base scores
    private $intents = [
        'check_in' => ['check in' => 1.0, 'check-in' => 1.0, 'arrive' => 0.6, 'arriving' => 0.6, 'time' => 0.4, 'early' => 0.5],
        'check_out' => ['check out' => 1.0, 'check-out' => 1.0, 'leave' => 0.6, 'leaving' => 0.6, 'late' => 0.5],
        'parking' => ['park' => 0.8, 'parking' => 1.0, 'car' => 0.6, 'vehicle' => 0.5, 'garage' => 0.8],
        'pets' => ['pet' => 1.0, 'pets' => 1.0, 'dog' => 0.8, 'cat' => 0.8, 'animal' => 0.6],
        'wifi' => ['wifi' => 1.0, 'wi-fi' => 1.0, 'internet' => 0.8, 'connection' => 0.5, 'password' => 0.6],
        'location' => ['location' => 1.0, 'address' => 0.8, 'find' => 0.5, 'directions' => 0.8, 'map' => 0.6]
    ];

    private $urgent_keywords = [
        'leak' => 1.0, 'locked out' => 1.0, 'emergency' => 1.0, 'police' => 1.0, 'hospital' => 1.0,
        'fire' => 1.0, 'flood' => 1.0, 'broken' => 0.7, 'cancel' => 0.8, 'refund' => 0.8, 'smell' => 0.6
    ];

    public function generateSuggestions($message, $context) {
        $cache_key = md5($message . json_encode($context));
        if (isset(self::$cache[$cache_key])) {
            return self::$cache[$cache_key];
        }

        $scores = $this->scoreIntents($message);
        $suggestions = [];

        // Threshold for intent match
        $threshold = 0.8;

        foreach ($scores as $intent => $score) {
            if ($score >= $threshold) {
                $suggestion = $this->buildResponse($intent, $context);
                if ($suggestion) {
                    $suggestions[] = $suggestion;
                }
            }
        }

        self::$cache[$cache_key] = $suggestions;
        return $suggestions;
    }

    public function detectUrgency($message) {
        $lower_msg = strtolower($message);
        $highest_score = 0;
        $reason = null;

        foreach ($this->urgent_keywords as $word => $weight) {
            if (strpos($lower_msg, $word) !== false) {
                if ($weight > $highest_score) {
                    $highest_score = $weight;
                    $reason = "Guest mentioned: '$word'";
                }
            }
        }

        return [
            'is_urgent' => $highest_score >= 0.8,
            'reason' => $highest_score >= 0.8 ? $reason : null,
            'score' => $highest_score
        ];
    }

    private function scoreIntents($message) {
        $lower_msg = strtolower($message);
        $scores = [];

        foreach ($this->intents as $intent => $keywords) {
            $score = 0;
            foreach ($keywords as $word => $weight) {
                // Use word boundaries for accuracy if possible, or simple strpos
                if (preg_match("/\b" . preg_quote($word, "/") . "\b/i", $lower_msg)) {
                    $score += $weight;
                }
            }
            $scores[$intent] = min($score, 1.0); // Cap at 1.0
        }

        // Sort descending
        arsort($scores);
        return $scores;
    }

    private function buildResponse($intent, $context) {
        switch ($intent) {
            case 'check_in':
                $time = !empty($context['check_in_time']) ? date("g:i A", strtotime($context['check_in_time'])) : '3:00 PM';
                return "Check-in time is at $time. Let me know if you plan to arrive earlier, and we'll see if we can accommodate.";
            case 'check_out':
                $time = !empty($context['check_out_time']) ? date("g:i A", strtotime($context['check_out_time'])) : '11:00 AM';
                return "Check-out time is at $time. Please let me know if you need a late check-out.";
            case 'parking':
                $parking = !empty($context['parking_info']) ? $context['parking_info'] : 'Please let us know if you need parking arrangements.';
                return "Regarding parking: $parking.";
            case 'pets':
                // Check amenities string or array
                $amenities = isset($context['amenities']) ? strtolower($context['amenities']) : '';
                if (strpos($amenities, 'pet') !== false) {
                    return "Yes, we are pet-friendly! Please ensure your pets follow our house rules.";
                } else {
                    return "Unfortunately, pets are not allowed in this unit.";
                }
            case 'wifi':
                return "Yes, we have high-speed WiFi available. The details will be provided inside the unit upon your arrival.";
            case 'location':
                $address = !empty($context['address']) ? $context['address'] : 'our location';
                return "Our unit is located at $address. I can send you a map pin if needed.";
        }
        return null;
    }
}

class AIEngine {
    private $provider;

    public function __construct(AIEngineProvider $provider = null) {
        // Defaults to LocalNLPEngine. Could read from a config to switch to OpenAI API later.
        $this->provider = $provider ?: new LocalNLPEngine();
    }

    public function processMessage($message, $context) {
        $urgency = $this->provider->detectUrgency($message);
        $suggestions = $this->provider->generateSuggestions($message, $context);

        return [
            'is_urgent' => $urgency['is_urgent'],
            'urgent_reason' => $urgency['reason'],
            'suggestions' => $suggestions
        ];
    }
}
?>
