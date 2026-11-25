<?php
/**
 * Copyright (c) 2026 RooJ Solutions
 *
 * Based on the PHPWord writer (Copyright (c) 2011 PHPWord).
 *
 * This library is free software; you can redistribute it and/or
 * modify it under the terms of the GNU Lesser General Public
 * License as published by the Free Software Foundation; either
 * version 3 of the License, or (at your option) any later version.
 *
 * This library is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the GNU
 * Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public
 * License along with this library; if not, see
 * <https://www.gnu.org/licenses/>.
 *
 * @copyright  Copyright (c) 2026 RooJ Solutions
 * @license    https://www.gnu.org/licenses/lgpl-3.0.html    LGPL-3.0
 */

require_once 'Document/Excel/Writer/Excel2007/WriterPart.php';

/**
 * Styles for one workbook.
 * Index 0 is General. Index 1 is header (bold, wrap, grey fill).
 * header is the only built-in style. Other styles are Document_Excel_Style
 * objects appended to this list. A format code passed to writeNumber or
 * writeDate is only that format. The first use takes the next index from 2.
 */
class Document_Excel_Writer_Excel2007_Styles extends Document_Excel_Writer_Excel2007_WriterPart implements ArrayAccess
{
    var $used = array();
    var $byKey = array();
    var $items = array();
    var $header;

    function __construct()
    {
        require_once 'Document/Excel/Style.php';
        $this->header = new Document_Excel_Style(array(
            'bold' => true,
            'fill' => 'FFD9D9D9',
            'wrap' => true,
            'vertical' => 'center',
        ));
    }

    function offsetExists($offset): bool
    {
        return isset($this->items[$offset]);
    }

    function offsetGet($offset): mixed
    {
        return $this->items[$offset];
    }

    function offsetSet($offset, $value): void
    {
        if (!is_object($value) || !is_a($value, 'Document_Excel_Style')) {
            throw new Exception('Document_Excel styles take a Document_Excel_Style.');
        }
        if ($offset === null) {
            $this->items[] = $value;
        } else {
            $this->items[$offset] = $value;
        }
        $this->index($value);
    }

    function offsetUnset($offset): void
    {
        unset($this->items[$offset]);
    }

    function index($name)
    {
        if (is_object($name)) {
            $key = spl_object_hash($name);
        } else {
            if ($name === '' || $name === 'general') {
                return 0;
            }
            if ($name === 'header') {
                return 1;
            }
            $key = $name;
        }
        if (isset($this->used[$key])) {
            return $this->used[$key];
        }
        $this->byKey[$key] = $name;
        $this->used[$key] = count($this->used) + 2;
        return $this->used[$key];
    }

    function writeStyles()
    {
        $objWriter = $this->xmlWriter();
        $objWriter->startDocument('1.0', 'UTF-8', 'yes');
        $objWriter->startElement('styleSheet');
        $objWriter->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        $builtin = array(
            '0' => '1',
            '0.00' => '2',
            '#,##0' => '3',
            '#,##0.00' => '4',
            '0%' => '9',
            '0.00%' => '10',
        );
        $custom = array();
        $nextCustom = 164;
        foreach ($this->used as $key => $index) {
            $format = $this->styleOf($this->byKey[$key])->format;
            if ($format === '' || isset($builtin[$format]) || isset($custom[$format])) {
                continue;
            }
            $custom[$format] = (string) $nextCustom;
            $nextCustom++;
        }
        if (count($custom)) {
            $objWriter->startElement('numFmts');
            $objWriter->writeAttribute('count', count($custom));
            foreach ($custom as $code => $id) {
                $this->numFmt($objWriter, $id, $code);
            }
            $objWriter->endElement();
        }

        $fonts = array('0|11|Calibri' => '0');
        $fills = array();
        $this->collectFont($fonts, $this->header);
        $this->collectFill($fills, $this->header);
        foreach ($this->used as $key => $index) {
            $style = $this->styleOf($this->byKey[$key]);
            $this->collectFont($fonts, $style);
            $this->collectFill($fills, $style);
        }

        $objWriter->startElement('fonts');
        $objWriter->writeAttribute('count', count($fonts));
        foreach ($fonts as $key => $id) {
            $this->font($objWriter, $key);
        }
        $objWriter->endElement();

        $objWriter->startElement('fills');
        $objWriter->writeAttribute('count', 2 + count($fills));
        $this->fill($objWriter, 'none', '');
        $this->fill($objWriter, 'gray125', '');
        foreach ($fills as $rgb => $id) {
            $this->fill($objWriter, 'solid', $rgb);
        }
        $objWriter->endElement();

        $objWriter->startElement('borders');
        $objWriter->writeAttribute('count', '1');
        $objWriter->startElement('border');
        foreach (array('left', 'right', 'top', 'bottom', 'diagonal') as $edge) {
            $objWriter->writeElement($edge, '');
        }
        $objWriter->endElement();
        $objWriter->endElement();

        $objWriter->startElement('cellStyleXfs');
        $objWriter->writeAttribute('count', '1');
        $this->xf($objWriter, '0', '0', '0', false);
        $objWriter->endElement();

        $objWriter->startElement('cellXfs');
        $objWriter->writeAttribute('count', 2 + count($this->used));
        $this->xf($objWriter, '0', '0', '0', false);
        $this->writeXf($objWriter, $this->header, $builtin, $custom, $fonts, $fills);
        foreach ($this->used as $key => $index) {
            $this->writeXf($objWriter, $this->styleOf($this->byKey[$key]), $builtin, $custom, $fonts, $fills);
        }
        $objWriter->endElement();

        $objWriter->startElement('cellStyles');
        $objWriter->writeAttribute('count', '1');
        $objWriter->startElement('cellStyle');
        $objWriter->writeAttribute('name', 'Normal');
        $objWriter->writeAttribute('xfId', '0');
        $objWriter->writeAttribute('builtinId', '0');
        $objWriter->endElement();
        $objWriter->endElement();

        $objWriter->endElement();
        return $this->finish($objWriter);
    }

    function numFmt($objWriter, $id, $code)
    {
        $objWriter->startElement('numFmt');
        $objWriter->writeAttribute('numFmtId', $id);
        $objWriter->writeAttribute('formatCode', $code);
        $objWriter->endElement();
    }

    function styleOf($item)
    {
        if (is_object($item)) {
            return $item;
        }
        return new Document_Excel_Style(array('format' => $item));
    }

    function fontKey($style)
    {
        $bold = !empty($style->bold) ? '1' : '0';
        $size = $style->size !== '' ? $style->size : '11';
        $name = $style->name !== '' ? $style->name : 'Calibri';
        return $bold . '|' . $size . '|' . $name;
    }

    function collectFont(&$fonts, $style)
    {
        if (empty($style->bold) && $style->size === '' && $style->name === '') {
            return;
        }
        $key = $this->fontKey($style);
        if (!isset($fonts[$key])) {
            $fonts[$key] = (string) count($fonts);
        }
    }

    function collectFill(&$fills, $style)
    {
        if ($style->fill === '' || isset($fills[$style->fill])) {
            return;
        }
        $fills[$style->fill] = (string) (count($fills) + 2);
    }

    function writeXf($objWriter, $style, $builtin, $custom, $fonts, $fills)
    {
        $format = $style->format;
        if ($format === '') {
            $fmt = '0';
        } else {
            $fmt = isset($builtin[$format]) ? $builtin[$format] : $custom[$format];
        }
        $fontId = isset($fonts[$this->fontKey($style)]) ? $fonts[$this->fontKey($style)] : '0';
        $fillId = ($style->fill !== '' && isset($fills[$style->fill])) ? $fills[$style->fill] : '0';
        $this->xf($objWriter, $fmt, $fontId, $fillId, $style);
    }

    function font($objWriter, $key)
    {
        $part = explode('|', $key);
        $objWriter->startElement('font');
        if ($part[0] === '1') {
            $objWriter->writeElement('b', '');
        }
        $objWriter->startElement('sz');
        $objWriter->writeAttribute('val', $part[1]);
        $objWriter->endElement();
        $objWriter->startElement('name');
        $objWriter->writeAttribute('val', $part[2]);
        $objWriter->endElement();
        $objWriter->endElement();
    }

    function fill($objWriter, $pattern, $rgb)
    {
        $objWriter->startElement('fill');
        $objWriter->startElement('patternFill');
        $objWriter->writeAttribute('patternType', $pattern);
        if ($rgb !== '') {
            $objWriter->startElement('fgColor');
            $objWriter->writeAttribute('rgb', $rgb);
            $objWriter->endElement();
            $objWriter->startElement('bgColor');
            $objWriter->writeAttribute('indexed', '64');
            $objWriter->endElement();
        }
        $objWriter->endElement();
        $objWriter->endElement();
    }

    function xf($objWriter, $numFmtId, $fontId, $fillId, $style)
    {
        $objWriter->startElement('xf');
        $objWriter->writeAttribute('numFmtId', $numFmtId);
        $objWriter->writeAttribute('fontId', $fontId);
        $objWriter->writeAttribute('fillId', $fillId);
        $objWriter->writeAttribute('borderId', '0');
        $objWriter->writeAttribute('xfId', '0');
        if ($numFmtId !== '0') {
            $objWriter->writeAttribute('applyNumberFormat', '1');
        }
        if ($fontId !== '0') {
            $objWriter->writeAttribute('applyFont', '1');
        }
        if ($fillId !== '0') {
            $objWriter->writeAttribute('applyFill', '1');
        }
        if ($style && ($style->align !== '' || $style->vertical !== '' || $style->wrap)) {
            $objWriter->writeAttribute('applyAlignment', '1');
            $objWriter->startElement('alignment');
            if ($style->align !== '') {
                $objWriter->writeAttribute('horizontal', $style->align);
            }
            if ($style->vertical !== '') {
                $objWriter->writeAttribute('vertical', $style->vertical);
            }
            if ($style->wrap) {
                $objWriter->writeAttribute('wrapText', '1');
            }
            $objWriter->endElement();
        }
        $objWriter->endElement();
    }
}
