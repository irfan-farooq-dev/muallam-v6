<?php

namespace App\Services\Pdf;

use setasign\Fpdi\Fpdi;

/**
 * FPDI with see-through drawing (a PDF ExtGState with fill/stroke opacity), so a watermark can sit on top of a page,
 * scanned pages included, without hiding what is underneath.
 */
class TransparentFpdi extends Fpdi
{
    /**
     * Opacity states used in the document, keyed by "/GSn" number.
     *
     * @var array<int, array{alpha: float, n?: int}>
     */
    protected array $opacityStates = [];

    /**
     * Sets the opacity (0 = invisible, 1 = solid) for what is drawn next on the current page.
     */
    public function setOpacity(float $alpha): void
    {
        $alpha = max(0.0, min(1.0, $alpha));
        $number = null;

        foreach ($this->opacityStates as $key => $state) {
            if (abs($state['alpha'] - $alpha) < 0.0001) {
                $number = $key;
                break;
            }
        }

        if ($number === null) {
            $number = count($this->opacityStates) + 1;
            $this->opacityStates[$number] = ['alpha' => $alpha];
        }

        $this->_out(sprintf('/GS%d gs', $number));
    }

    protected function _putresources()
    {
        foreach ($this->opacityStates as $key => $state) {
            $this->_newobj();
            $this->opacityStates[$key]['n'] = $this->n;
            $this->_put(sprintf('<</Type /ExtGState /ca %.3F /CA %.3F /BM /Normal>>', $state['alpha'], $state['alpha']));
            $this->_put('endobj');
        }

        parent::_putresources();
    }

    protected function _putresourcedict()
    {
        parent::_putresourcedict();

        if ($this->opacityStates === []) {
            return;
        }

        $this->_put('/ExtGState <<');

        foreach ($this->opacityStates as $key => $state) {
            $this->_put(sprintf('/GS%d %d 0 R', $key, $state['n'] ?? 0));
        }

        $this->_put('>>');
    }
}
