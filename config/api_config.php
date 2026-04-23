<?php
// config/api_config.php
// Set your Anthropic API key here for the OCR schedule upload feature.
// Get your key from: https://console.anthropic.com/

define('ANTHROPIC_API_KEY', '');  // ← paste your API key here

// If blank, the OCR feature will gracefully skip extraction
// and the officer can set availability manually after viewing the uploaded image.
