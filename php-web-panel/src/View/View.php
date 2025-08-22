<?php
/**
 * BlackNet v2 - View System
 *
 * Template rendering with security features
 */

namespace BlackNet\View;

use Exception;

class View
{
    /** @var string */
    private string $viewsPath;

    /** @var string */
    private string $templatesPath;

    /** @var array */
    private array $data = [];

    /** @var array */
    private array $sections = [];

    /** @var string|null */
    private ?string $currentSection = null;

    /**
     * View constructor
     */
    public function __construct(string $viewsPath, string $templatesPath)
    {
        $this->viewsPath = rtrim($viewsPath, '/');
        $this->templatesPath = rtrim($templatesPath, '/');
    }

    /**
     * Render a view
     */
    public function render(string $view, array $data = []): string
    {
        $this->data = array_merge($this->data, $data);
        $viewFile = $this->getViewFile($view);

        if (!file_exists($viewFile)) {
            throw new Exception("View file not found: {$view}");
        }

        // Extract data to make variables available in template
        extract($this->data);

        // Start output buffering
        ob_start();

        try {
            include $viewFile;
            $content = ob_get_clean();

            // If using a layout, wrap content
            if (isset($this->data['layout'])) {
                $content = $this->renderLayout($this->data['layout'], $content);
            }

            return $content;

        } catch (Exception $e) {
            ob_end_clean();
            throw $e;
        }
    }

    /**
     * Render layout
     */
    private function renderLayout(string $layout, string $content): string
    {
        $layoutFile = $this->getLayoutFile($layout);

        if (!file_exists($layoutFile)) {
            throw new Exception("Layout file not found: {$layout}");
        }

        // Set content for layout
        $this->data['content'] = $content;

        extract($this->data);
        ob_start();

        try {
            include $layoutFile;
            return ob_get_clean();
        } catch (Exception $e) {
            ob_end_clean();
            throw $e;
        }
    }

    /**
     * Share data with all views
     */
    public function share(string $key, $value): void
    {
        $this->data[$key] = $value;
    }

    /**
     * Get shared data
     */
    public function getShared(string $key = null)
    {
        if ($key === null) {
            return $this->data;
        }

        return $this->data[$key] ?? null;
    }

    /**
     * Start a section
     */
    public function startSection(string $name): void
    {
        $this->currentSection = $name;
        ob_start();
    }

    /**
     * End a section
     */
    public function endSection(): void
    {
        if ($this->currentSection === null) {
            throw new Exception('No section started');
        }

        $this->sections[$this->currentSection] = ob_get_clean();
        $this->currentSection = null;
    }

    /**
     * Get section content
     */
    public function section(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    /**
     * Check if section exists
     */
    public function hasSection(string $name): bool
    {
        return isset($this->sections[$name]);
    }

    /**
     * Include a partial view
     */
    public function partial(string $view, array $data = []): string
    {
        $oldData = $this->data;
        $this->data = array_merge($this->data, $data);

        $output = $this->render($view);

        $this->data = $oldData;

        return $output;
    }

    /**
     * Escape HTML output
     */
    public function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Generate asset URL
     */
    public function asset(string $path): string
    {
        return '/assets/' . ltrim($path, '/');
    }

    /**
     * Generate URL
     */
    public function url(string $path): string
    {
        return '/' . ltrim($path, '/');
    }

    /**
     * Get current route
     */
    public function currentRoute(): string
    {
        return $_SERVER['REQUEST_URI'] ?? '/';
    }

    /**
     * Check if current route matches
     */
    public function isActive(string $route): bool
    {
        return $this->currentRoute() === $route;
    }

    /**
     * Get view file path
     */
    private function getViewFile(string $view): string
    {
        return $this->viewsPath . '/' . str_replace('.', '/', $view) . '.php';
    }

    /**
     * Get layout file path
     */
    private function getLayoutFile(string $layout): string
    {
        return $this->templatesPath . '/' . $layout . '.php';
    }

    /**
     * Get available views
     */
    public function getAvailableViews(): array
    {
        return $this->scanDirectory($this->viewsPath);
    }

    /**
     * Get available layouts
     */
    public function getAvailableLayouts(): array
    {
        return $this->scanDirectory($this->templatesPath);
    }

    /**
     * Scan directory for files
     */
    private function scanDirectory(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $relativePath = str_replace($directory . '/', '', $file->getPathname());
                $files[] = str_replace('/', '.', $relativePath);
            }
        }

        return $files;
    }

    /**
     * Get view statistics
     */
    public function getStats(): array
    {
        return [
            'views_path' => $this->viewsPath,
            'templates_path' => $this->templatesPath,
            'available_views' => count($this->getAvailableViews()),
            'available_layouts' => count($this->getAvailableLayouts()),
            'shared_data_count' => count($this->data),
            'sections_count' => count($this->sections)
        ];
    }
}