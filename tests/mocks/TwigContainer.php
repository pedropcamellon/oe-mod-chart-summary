<?php

namespace OpenEMR\Core;

/**
 * Mock TwigEnvironment for testing
 */
class MockTwigEnvironment
{
    public static $captureRender = false;
    public static $lastRender;
    private $templatePath;

    public function __construct($templatePath = '')
    {
        $this->templatePath = $templatePath;
    }

    public function render($template, $variables = [])
    {
        if (self::$captureRender) {
            self::$lastRender = ['template' => $template, 'variables' => $variables];
        }
        // For testing, return a simple rendered string
        return '<div>Mock Template: ' . htmlspecialchars($template) . '</div>';
    }
}

/**
 * Mock TwigContainer class for testing
 */
class TwigContainer
{
    private $twig;
    private $templatePath;

    /**
     * Constructor
     * @param string $templatePath Optional template path
     * @param mixed $kernel Optional kernel (ignored in mock)
     */
    public function __construct($templatePath = '', $kernel = null)
    {
        $this->templatePath = $templatePath;
        // Create a mock Twig environment instead of the real one
        $this->twig = new MockTwigEnvironment($templatePath);
    }

    /**
     * Get the Twig environment
     *
     * @return MockTwigEnvironment The mock Twig environment
     */
    public function getTwig()
    {
        return $this->twig;
    }
}
