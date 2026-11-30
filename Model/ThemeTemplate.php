<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Model;

use Magento\Email\Model\Template;

class ThemeTemplate extends Template
{
    /**
     * Load a default template from the theme given in the template ID (like "template_id/Vendor/theme")
     *
     * @param string $templateId
     * @return $this
     */
    public function loadDefault($templateId)
    {
        $parts = $this->emailConfig->parseTemplateIdParts((string)$templateId);
        if (!empty($parts['theme'])) {
            $this->setForcedTheme($parts['templateId'], $parts['theme']);
        }

        return parent::loadDefault($parts['templateId']);
    }
}
