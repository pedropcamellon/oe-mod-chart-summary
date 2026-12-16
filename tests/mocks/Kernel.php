<?php

namespace OpenEMR\Common\Kernel;

use OpenEMR\Core\TwigContainer;

/**
 * Mock Kernel class for testing
 */
class Kernel
{
    private $twigContainer;
    private $eventDispatcher;

    /**
     * Get the Twig container
     *
     * @return TwigContainer
     */
    public function getTwigContainer()
    {
        if (!$this->twigContainer) {
            $this->twigContainer = new TwigContainer();
        }
        return $this->twigContainer;
    }

    /**
     * Get the event dispatcher
     *
     * @return EventDispatcher
     */
    public function getEventDispatcher()
    {
        if (!$this->eventDispatcher) {
            $this->eventDispatcher = new EventDispatcher();
        }
        return $this->eventDispatcher;
    }
}

/**
 * Mock EventDispatcher class for testing
 */
class EventDispatcher
{
    public function dispatch($event, $eventName = null)
    {
        // Mock implementation
        return $event;
    }
}
