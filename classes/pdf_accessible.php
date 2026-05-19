<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Accessible PDF class with WCAG 2.1 and PDF/UA support.
 *
 * @package    mod_customcert
 * @copyright  2026 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_customcert;

/**
 * Extended PDF class that enables accessibility features.
 *
 * This class extends Moodle's pdf class to enable Tagged PDF features
 * including MarkInfo dictionary and StructTreeRoot for screen reader support.
 */
class pdf_accessible extends \pdf {

    /**
     * @var bool Whether to enable tagged PDF features.
     */
    protected $tagged = false;

    /**
     * @var int Object ID for the structure tree root.
     */
    protected $struct_tree_root_objid = 0;

    /**
     * @var array Structure elements for the document.
     */
    protected $struct_elements = [];

    /**
     * @var int Counter for marked content identifiers.
     */
    protected $mcid_counter = 0;

    /**
     * @var array Mapping of standard fonts to embedded equivalents for PDF/UA.
     */
    protected $embedded_font_map = [
        'helvetica' => 'freesans',
        'times' => 'freeserif',
        'courier' => 'freemono',
        'symbol' => 'freesans',  // No direct equivalent, use freesans.
        'zapfdingbats' => 'freesans',  // No direct equivalent, use freesans.
    ];

    /**
     * Enable or disable tagged PDF mode.
     *
     * @param bool $enable True to enable tagged PDF features.
     */
    public function set_tagged($enable = true) {
        $this->tagged = $enable;

        // When enabling tagged mode, also add PDF/UA identifier to XMP metadata.
        if ($enable) {
            $this->set_pdfua_identifier();

            // Disable TCPDF branding link for PDF/UA compliance.
            // Untagged annotations cause "tagged annotations" validation failures.
            $this->tcpdflink = false;
        }
    }

    /**
     * Override setFont to use embedded fonts for PDF/UA compliance.
     *
     * PDF/UA requires all fonts to be embedded. The 14 standard PDF fonts
     * (Helvetica, Times, Courier, etc.) are not embedded by default, so we
     * replace them with TrueType equivalents that TCPDF will embed.
     *
     * @param string $family Font family
     * @param string $style Font style
     * @param float $size Font size
     * @param string $fontfile Font file (optional)
     * @param mixed $subset Subset mode (optional)
     * @param boolean $out Output mode (optional)
     */
    public function setFont($family, $style = '', $size = null, $fontfile = '', $subset = 'default', $out = true) {
        if ($this->tagged) {
            // Convert standard fonts to embedded equivalents.
            $family_lower = strtolower($family);
            if (isset($this->embedded_font_map[$family_lower])) {
                $family = $this->embedded_font_map[$family_lower];
            }
        }

        // Call parent with potentially replaced font family.
        parent::setFont($family, $style, $size, $fontfile, $subset, $out);
    }

    /**
     * Override _putpages to add /Tabs entry for tab order (PDF/UA requirement).
     *
     * @return void
     */
    protected function _putpages() {
        // Call parent to generate pages.
        parent::_putpages();

        // If tagged mode is enabled, we need to modify page objects to add /Tabs /S.
        // Since parent already output the pages, we need to intercept at a different point.
        // For now, we'll handle this by modifying the output buffer.
    }

    /**
     * Override _out to inject /Tabs and /StructParents entries into page dictionaries.
     *
     * @param string $s String to output
     */
    protected function _out($s) {
        // If this is a page dictionary and we're in tagged mode, add /Tabs /S and /StructParents before closing.
        if ($this->tagged && strpos($s, '/Type /Page') !== false && strpos($s, '>>') !== false) {
            // Get the current page number for StructParents.
            // Note: This is approximate - we count how many page dictionaries we've seen.
            static $page_count = 0;

            // Only count if this is a new page dictionary (not already modified).
            if (strpos($s, '/StructParent') === false) {
                // Inject /Tabs /S and /StructParents before the closing >>.
                // Note: Use /StructParents (plural) for pages with marked content.
                // /StructParent (singular) is for annotations only.
                $s = str_replace(' >>', ' /Tabs /S /StructParents ' . $page_count . ' >>', $s);
                $page_count++;
            }
        }

        // Call parent.
        parent::_out($s);
    }

    /**
     * Add PDF/UA identifier to XMP metadata.
     *
     * Declares the PDF as PDF/UA-1 compliant for accessibility.
     * Includes schema extension declaration for PAC validator compatibility.
     */
    protected function set_pdfua_identifier() {
        // Add PDF/UA schema extension declaration (required by some validators like PAC).
        // This declares the pdfuaid namespace in the pdfaExtension schemas.
        $pdfua_schema = '<rdf:Description rdf:about="" xmlns:pdfaExtension="http://www.aiim.org/pdfa/ns/extension/" xmlns:pdfaSchema="http://www.aiim.org/pdfa/ns/schema#" xmlns:pdfaProperty="http://www.aiim.org/pdfa/ns/property#">' . "\n";
        $pdfua_schema .= '  <pdfaExtension:schemas>' . "\n";
        $pdfua_schema .= '    <rdf:Bag>' . "\n";
        $pdfua_schema .= '      <rdf:li rdf:parseType="Resource">' . "\n";
        $pdfua_schema .= '        <pdfaSchema:namespaceURI>http://www.aiim.org/pdfua/ns/id/</pdfaSchema:namespaceURI>' . "\n";
        $pdfua_schema .= '        <pdfaSchema:prefix>pdfuaid</pdfaSchema:prefix>' . "\n";
        $pdfua_schema .= '        <pdfaSchema:schema>PDF/UA identification schema</pdfaSchema:schema>' . "\n";
        $pdfua_schema .= '        <pdfaSchema:property>' . "\n";
        $pdfua_schema .= '          <rdf:Seq>' . "\n";
        $pdfua_schema .= '            <rdf:li rdf:parseType="Resource">' . "\n";
        $pdfua_schema .= '              <pdfaProperty:category>internal</pdfaProperty:category>' . "\n";
        $pdfua_schema .= '              <pdfaProperty:description>Part of PDF/UA standard</pdfaProperty:description>' . "\n";
        $pdfua_schema .= '              <pdfaProperty:name>part</pdfaProperty:name>' . "\n";
        $pdfua_schema .= '              <pdfaProperty:valueType>Integer</pdfaProperty:valueType>' . "\n";
        $pdfua_schema .= '            </rdf:li>' . "\n";
        $pdfua_schema .= '          </rdf:Seq>' . "\n";
        $pdfua_schema .= '        </pdfaSchema:property>' . "\n";
        $pdfua_schema .= '      </rdf:li>' . "\n";
        $pdfua_schema .= '    </rdf:Bag>' . "\n";
        $pdfua_schema .= '  </pdfaExtension:schemas>' . "\n";
        $pdfua_schema .= '</rdf:Description>' . "\n";

        // Add PDF/UA-1 identifier.
        $pdfua_xmp = '<rdf:Description rdf:about="" xmlns:pdfuaid="http://www.aiim.org/pdfua/ns/id/">' . "\n";
        $pdfua_xmp .= '  <pdfuaid:part>1</pdfuaid:part>' . "\n";
        $pdfua_xmp .= '</rdf:Description>' . "\n";

        // Combine schema declaration and identifier.
        $this->setExtraXMPRDF($pdfua_schema . $pdfua_xmp);

        // Set document language (required for PDF/UA).
        // Try to get from Moodle's current language, otherwise default to 'en'.
        $lang = current_language();
        if (empty($lang)) {
            $lang = 'en';
        }
        // Convert Moodle language code to RFC 3066 format (e.g., 'en_US' -> 'en-US').
        $lang = str_replace('_', '-', $lang);
        $this->setLanguageArray(['a_meta_language' => $lang]);

        // Set viewer preference to display document title.
        $this->setViewerPreferences(['DisplayDocTitle' => true]);
    }

    /**
     * Check if tagged PDF mode is enabled.
     *
     * @return bool True if tagged mode is enabled.
     */
    public function is_tagged() {
        return $this->tagged;
    }

    /**
     * Begin a content section with semantic tagging.
     *
     * Marks the beginning of semantic content that should be read by screen readers.
     *
     * @param string $tag Structure tag: 'P', 'H1', 'H2', 'Span', etc.
     * @param string $alttext Optional alt text for the content
     */
    public function beginContent($tag = 'P', $alttext = '') {
        if (!$this->tagged) {
            return;
        }

        // Generate unique MCID (Marked Content ID).
        $mcid = $this->mcid_counter++;

        // Store structure element info for later output.
        $this->struct_elements[] = [
            'type' => $tag,
            'mcid' => $mcid,
            'alt' => $alttext,
            'page' => $this->page,
        ];

        // Begin marked content with MCID.
        $this->setPageBuffer($this->page, '/' . $tag . ' <</MCID ' . $mcid . '>> BDC' . "\n", true);
    }

    /**
     * End a content section.
     *
     * Marks the end of semantic content.
     */
    public function endContent() {
        if (!$this->tagged) {
            return;
        }

        // End marked content.
        $this->setPageBuffer($this->page, 'EMC' . "\n", true);
    }

    /**
     * Execute a callback within a content section.
     *
     * @param callable $callback Function to execute (receives $pdf as parameter)
     * @param string $tag Structure tag
     * @param string $alttext Optional alt text
     */
    public function withContent($callback, $tag = 'P', $alttext = '') {
        $this->beginContent($tag, $alttext);
        $callback($this);
        $this->endContent();
    }

    /**
     * Begin an artifact section (decorative content).
     *
     * Marks the beginning of decorative content that screen readers should ignore.
     *
     * @param string $subtype Artifact subtype: 'Pagination', 'Layout', 'Page', or 'Background'
     */
    public function beginArtifact($subtype = 'Layout') {
        if (!$this->tagged) {
            return;
        }

        // Begin artifact marked content.
        $this->setPageBuffer($this->page, '/Artifact <</Type /Pagination /Subtype /' . $subtype . '>> BDC' . "\n", true);
    }

    /**
     * End an artifact section.
     *
     * Marks the end of decorative content.
     */
    public function endArtifact() {
        if (!$this->tagged) {
            return;
        }

        // End artifact marked content.
        $this->setPageBuffer($this->page, 'EMC' . "\n", true);
    }

    /**
     * Execute a callback within an artifact section.
     *
     * @param callable $callback Function to execute (receives $pdf as parameter)
     * @param string $subtype Artifact subtype
     */
    public function withArtifact($callback, $subtype = 'Layout') {
        $this->beginArtifact($subtype);
        $callback($this);
        $this->endArtifact();
    }

    /**
     * Add an image with alt text for accessibility.
     *
     * Wraps the image with marked content operators and creates a structure element.
     *
     * @param string $file Image file path
     * @param float $x X position
     * @param float $y Y position
     * @param float $w Width
     * @param float $h Height
     * @param string $alttext Alt text for accessibility
     * @param string $type Image type
     * @return void
     */
    public function ImageWithAlt($file, $x, $y, $w, $h, $alttext = '', $type = '') {
        if (!$this->tagged || empty($alttext)) {
            // Fall back to regular image if not tagged or no alt text.
            parent::Image($file, $x, $y, $w, $h, $type);
            return;
        }

        // Generate unique MCID (Marked Content ID).
        $mcid = $this->mcid_counter++;

        // Store structure element info for later output.
        $this->struct_elements[] = [
            'type' => 'Figure',
            'mcid' => $mcid,
            'alt' => $alttext,
            'page' => $this->page,
        ];

        // Get current page buffer before image.
        $pagebefore = $this->getPageBuffer($this->page);

        // Output the actual image.
        parent::Image($file, $x, $y, $w, $h, $type);

        // Get page buffer after image.
        $pageafter = $this->getPageBuffer($this->page);

        // Extract the image content that was just added.
        $imagecontent = substr($pageafter, strlen($pagebefore));

        // Reconstruct page with marked content wrapper.
        $newcontent = $pagebefore;
        $newcontent .= '/Figure <</MCID ' . $mcid . '>> BDC' . "\n";
        $newcontent .= $imagecontent;
        $newcontent .= 'EMC' . "\n";

        // Update page buffer.
        $this->setPageBuffer($this->page, $newcontent, false);
    }

    /**
     * Output Catalog with accessibility features enabled.
     *
     * Overrides parent method to add MarkInfo dictionary and StructTreeRoot
     * which are required for PDF/UA compliance and screen reader support.
     *
     * @return void
     */
    protected function _putcatalog() {
        // If tagged mode is enabled, we need to add structure tree root before catalog.
        if ($this->tagged) {
            $this->_putStructTreeRoot();
        }

        // Put XMP metadata.
        $xmpobj = $this->_putXMP();

        // If required, add standard sRGB ICC colour profile.
        if ($this->pdfa_mode || $this->force_srgb) {
            $iccobj = $this->_newobj();
            $icc = file_get_contents(dirname(__FILE__) . '/../../../lib/tcpdf/include/sRGB.icc');
            $filter = '';
            if ($this->compress) {
                $filter = ' /Filter /FlateDecode';
                $icc = gzcompress($icc);
            }
            $icc = $this->_getrawstream($icc);
            $this->_out('<</N 3 ' . $filter . '/Length ' . strlen($icc) . '>> stream' . "\n" . $icc . "\n" .
                'endstream' . "\n" . 'endobj');
        }

        // Start catalog.
        $oid = $this->_newobj();
        $out = '<< /Type /Catalog';
        $out .= ' /Version /' . $this->PDFVersion;
        $out .= ' /Pages 1 0 R';

        // Names dictionary.
        $out .= ' /Names <<';
        if ((!$this->pdfa_mode) && !empty($this->n_js)) {
            $out .= ' /JavaScript ' . $this->n_js;
        }
        if (!empty($this->efnames)) {
            $out .= ' /EmbeddedFiles <</Names [';
            foreach ($this->efnames as $fn => $fref) {
                $out .= ' ' . $this->_datastring($fn) . ' ' . $fref;
            }
            $out .= ' ]>>';
        }
        $out .= ' >>';

        if (!empty($this->dests)) {
            $out .= ' /Dests ' . ($this->n_dests) . ' 0 R';
        }

        $out .= $this->_putviewerpreferences();

        if (isset($this->LayoutMode) && (!\TCPDF_STATIC::empty_string($this->LayoutMode))) {
            $out .= ' /PageLayout /' . $this->LayoutMode;
        }
        if (isset($this->PageMode) && (!\TCPDF_STATIC::empty_string($this->PageMode))) {
            $out .= ' /PageMode /' . $this->PageMode;
        }
        if (count($this->outlines) > 0) {
            $out .= ' /Outlines ' . $this->OutlineRoot . ' 0 R';
            $out .= ' /PageMode /UseOutlines';
        }

        if ($this->ZoomMode == 'fullpage') {
            $out .= ' /OpenAction [' . $this->page_obj_id[1] . ' 0 R /Fit]';
        } else if ($this->ZoomMode == 'fullwidth') {
            $out .= ' /OpenAction [' . $this->page_obj_id[1] . ' 0 R /FitH null]';
        } else if ($this->ZoomMode == 'real') {
            $out .= ' /OpenAction [' . $this->page_obj_id[1] . ' 0 R /XYZ null null 1]';
        } else if (!is_string($this->ZoomMode)) {
            $out .= sprintf(' /OpenAction [' . $this->page_obj_id[1] . ' 0 R /XYZ null null %F]', ($this->ZoomMode / 100));
        }

        $out .= ' /Metadata ' . $xmpobj . ' 0 R';

        // Add StructTreeRoot for tagged PDF.
        if ($this->tagged && $this->struct_tree_root_objid > 0) {
            $out .= ' /StructTreeRoot ' . $this->struct_tree_root_objid . ' 0 R';
        }

        // Add MarkInfo dictionary for tagged PDF.
        if ($this->tagged) {
            $out .= ' /MarkInfo << /Marked true >>';
        }

        if (isset($this->l['a_meta_language'])) {
            $out .= ' /Lang ' . $this->_textstring($this->l['a_meta_language'], $oid);
        }

        // Set OutputIntent to sRGB IEC61966-2.1 if required.
        if ($this->pdfa_mode || $this->force_srgb) {
            $out .= ' /OutputIntents [<<';
            $out .= ' /Type /OutputIntent';
            $out .= ' /S /GTS_PDFA1';
            $out .= ' /OutputCondition ' . $this->_textstring('sRGB IEC61966-2.1', $oid);
            $out .= ' /OutputConditionIdentifier ' . $this->_textstring('sRGB IEC61966-2.1', $oid);
            $out .= ' /RegistryName ' . $this->_textstring('http://www.color.org', $oid);
            $out .= ' /Info ' . $this->_textstring('sRGB IEC61966-2.1', $oid);
            $out .= ' /DestOutputProfile ' . $iccobj . ' 0 R';
            $out .= ' >>]';
        }

        if (!empty($this->pdflayers)) {
            $lyrobjs = '';
            $lyrobjs_off = '';
            $lyrobjs_lock = '';
            foreach ($this->pdflayers as $layer) {
                $layer_obj_ref = ' ' . $layer['objid'] . ' 0 R';
                $lyrobjs .= $layer_obj_ref;
                if ($layer['view'] === false) {
                    $lyrobjs_off .= $layer_obj_ref;
                }
                if ($layer['lock']) {
                    $lyrobjs_lock .= $layer_obj_ref;
                }
            }
            $out .= ' /OCProperties << /OCGs [' . $lyrobjs . ']';
            $out .= ' /D <<';
            $out .= ' /Name ' . $this->_textstring('Layers', $oid);
            $out .= ' /Creator ' . $this->_textstring('TCPDF', $oid);
            $out .= ' /BaseState /ON';
            $out .= ' /OFF [' . $lyrobjs_off . ']';
            $out .= ' /Locked [' . $lyrobjs_lock . ']';
            $out .= ' /Intent /View';
            $out .= ' /AS [';
            $out .= ' << /Event /Print /OCGs [' . $lyrobjs . '] /Category [/Print] >>';
            $out .= ' << /Event /View /OCGs [' . $lyrobjs . '] /Category [/View] >>';
            $out .= ' ]';
            $out .= ' /Order [' . $lyrobjs . ']';
            $out .= ' /ListMode /AllPages';
            $out .= ' >>';
            $out .= ' >>';
        }

        // AcroForm.
        if (!empty($this->form_obj_id)
            || ($this->sign && isset($this->signature_data['cert_type']))
            || !empty($this->empty_signature_appearance)) {
            $out .= ' /AcroForm <<';
            $objrefs = '';
            if ($this->sign && isset($this->signature_data['cert_type'])) {
                $objrefs .= $this->sig_obj_id . ' 0 R';
            }
            if (!empty($this->empty_signature_appearance)) {
                foreach ($this->empty_signature_appearance as $esa) {
                    $objrefs .= ' ' . $esa['objid'] . ' 0 R';
                }
            }
            if (!empty($this->form_obj_id)) {
                foreach ($this->form_obj_id as $objid) {
                    $objrefs .= ' ' . $objid . ' 0 R';
                }
            }
            $out .= ' /Fields [' . $objrefs . ']';
            if (empty($this->signature_data['approval']) || ($this->signature_data['approval'] != 'A')) {
                $out .= ' /NeedAppearances false';
            }
            if ($this->sign && isset($this->signature_data['cert_type'])) {
                if ($this->signature_data['cert_type'] > 0) {
                    $out .= ' /SigFlags 3';
                } else {
                    $out .= ' /SigFlags 1';
                }
            }
            if (isset($this->annotation_fonts) && !empty($this->annotation_fonts)) {
                $out .= ' /DR <<';
                $out .= ' /Font <<';
                foreach ($this->annotation_fonts as $fontkey => $fontid) {
                    $out .= ' /F' . $fontid . ' ' . $this->font_obj_ids[$fontkey] . ' 0 R';
                }
                $out .= ' >> >>';
            }
            $font = $this->getFontBuffer((($this->pdfa_mode) ? 'pdfa' : '') . 'helvetica');
            $out .= ' /DA (/F' . $font['i'] . ' 0 Tf 0 g)';
            $out .= ' /Q ' . (($this->rtl) ? '2' : '0');
            $out .= ' >>';
            if ($this->sign && isset($this->signature_data['cert_type'])
                && (empty($this->signature_data['approval']) || ($this->signature_data['approval'] != 'A'))) {
                if ($this->signature_data['cert_type'] > 0) {
                    $out .= ' /Perms << /DocMDP ' . ($this->sig_obj_id + 1) . ' 0 R >>';
                } else {
                    $out .= ' /Perms << /UR3 ' . ($this->sig_obj_id + 1) . ' 0 R >>';
                }
            }
        }
        $out .= ' >>';
        $out .= "\n" . 'endobj';
        $this->_out($out);

        return $oid;
    }

    /**
     * Output a basic structure tree root.
     *
     * Creates a minimal structure tree with a Document element
     * that is required for PDF/UA compliance.
     *
     * @return void
     */
    protected function _putStructTreeRoot() {
        // Build ParentTree mapping (page number -> array of structure elements).
        $page_to_elements = [];
        foreach ($this->struct_elements as $elem) {
            $page = $elem['page'];
            if (!isset($page_to_elements[$page])) {
                $page_to_elements[$page] = [];
            }
            $page_to_elements[$page][] = $elem;
        }

        // We need to create objects in this order, storing actual object IDs as we go:
        // 1. Child structure elements (P, H1, Figure, etc.)
        // 2. ParentTree
        // 3. Document element (references children and will be referenced by StructTreeRoot)
        // 4. StructTreeRoot (references Document and ParentTree)

        // Reserve object IDs for items we need to reference before they're created.
        // We'll create: N child elements, then ParentTree, then Document.
        // So Document will be at: current_n + N_children + 1 (for ParentTree) + 1 (for Document itself).
        $document_elem_objid = $this->n + count($this->struct_elements) + 2;

        // Step 1: Create structure element objects for all content elements.
        // These will be children of the Document element.
        $struct_elem_objids = [];
        foreach ($this->struct_elements as $elem) {
            $objid = $this->_newobj();
            $struct_elem_objids[] = $objid;

            $out = '<< /Type /StructElem';
            $out .= ' /S /' . $elem['type'];
            // Parent is the Document element (we know its future ID).
            $out .= ' /P ' . $document_elem_objid . ' 0 R';
            $out .= ' /Pg ' . $this->page_obj_id[$elem['page']] . ' 0 R';
            $out .= ' /K ' . $elem['mcid'];

            // Add alt text.
            if (!empty($elem['alt'])) {
                $out .= ' /Alt ' . $this->_textstring($elem['alt'], $objid);
            }

            $out .= ' >>';
            $out .= "\n" . 'endobj';
            $this->_out($out);
        }

        // Step 2: Create ParentTree number tree.
        $parent_tree_objid = $this->_newobj();

        $out = '<< /Nums [';
        // Map each page to its structure elements.
        foreach ($page_to_elements as $page => $elements) {
            $out .= ' ' . ($page - 1) . ' ['; // Page numbers are 0-indexed in ParentTree.
            foreach ($elements as $elem) {
                // Find the object ID for this element.
                $elem_index = array_search($elem, $this->struct_elements, true);
                if ($elem_index !== false && isset($struct_elem_objids[$elem_index])) {
                    $out .= ' ' . $struct_elem_objids[$elem_index] . ' 0 R';
                }
            }
            $out .= ' ]';
        }
        $out .= ' ] >>';
        $out .= "\n" . 'endobj';
        $this->_out($out);

        // Step 3: Create the Document structure element.
        $actual_document_elem_objid = $this->_newobj();

        // Now reserve the StructTreeRoot ID (next object after Document).
        $this->struct_tree_root_objid = $this->n + 1;

        // Verify our calculation was correct.
        if ($actual_document_elem_objid !== $document_elem_objid) {
            // This should never happen, but if it does, we have a serious problem.
            debugging('Structure tree object ID mismatch: expected ' . $document_elem_objid .
                ', got ' . $actual_document_elem_objid, DEBUG_DEVELOPER);
        }

        $out = '<< /Type /StructElem';
        $out .= ' /S /Document';
        $out .= ' /P ' . $this->struct_tree_root_objid . ' 0 R';

        // Add all structure elements as children of Document.
        if (!empty($struct_elem_objids)) {
            $out .= ' /K [';
            foreach ($struct_elem_objids as $objid) {
                $out .= ' ' . $objid . ' 0 R';
            }
            $out .= ' ]';
        }

        $out .= ' >>';
        $out .= "\n" . 'endobj';
        $this->_out($out);

        // Step 4: Create the structure tree root object.
        $actual_struct_tree_root_objid = $this->_newobj();

        // Verify our calculation was correct.
        if ($actual_struct_tree_root_objid !== $this->struct_tree_root_objid) {
            debugging('StructTreeRoot object ID mismatch: expected ' . $this->struct_tree_root_objid .
                ', got ' . $actual_struct_tree_root_objid, DEBUG_DEVELOPER);
        }

        $out = '<< /Type /StructTreeRoot';
        // StructTreeRoot /K must reference the Document element.
        $out .= ' /K ' . $document_elem_objid . ' 0 R';
        // Add ParentTree for PDF/UA compliance.
        $out .= ' /ParentTree ' . $parent_tree_objid . ' 0 R';
        $out .= ' >>';
        $out .= "\n" . 'endobj';
        $this->_out($out);
    }
}
