<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class PositionsTableScriptTest extends TestCase
{
    public function test_widget_clones_static_templates_and_writes_cells_as_text(): void
    {
        $script = (string) file_get_contents(public_path('js/positions-table.js'));

        $this->assertNotSame('', $script);
        $this->assertStringContainsString('document.createElement(\'template\')', $script);
        $this->assertStringContainsString('SHELL_TEMPLATE.content.cloneNode(true)', $script);
        $this->assertStringContainsString('ROW_TEMPLATE.content.cloneNode(true)', $script);
        $this->assertStringContainsString('cell.textContent = this.cellText(row[field])', $script);
        $this->assertStringContainsString('this._pendingEvents.push(data)', $script);
        $this->assertStringContainsString('this.replayPendingEvents()', $script);
        $this->assertStringNotContainsString('insertAdjacentHTML', $script);
        $this->assertDoesNotMatchRegularExpression('/innerHTML\s*=\s*[`\'"].*\$\{/', $script);
        $this->assertDoesNotMatchRegularExpression('/innerHTML\s*=\s*.*comment/', $script);
    }
}
