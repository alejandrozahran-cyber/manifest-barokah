import { test, expect } from 'bun:test';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../public/js/public-webmcp.js', import.meta.url), 'utf8');
const info = { name: 'Barokah Tour Indonesia', telephone: '+6285930005544', pages: [{ url: 'https://manifest.barokahevent.com/' }] };
const document = { getElementById: () => ({ textContent: JSON.stringify(info) }) };

test('registers safe public read-only tool on page load and executes it', async () => {
    let tool;
    runInNewContext(source, { navigator: { modelContext: { registerTool: value => { tool = value; } } }, document });
    expect(tool.name).toBe('public_site_info');
    expect(tool.description).toContain('Hanya baca');
    expect(tool.inputSchema.type).toBe('object');
    expect(tool.inputSchema.additionalProperties).toBe(false);
    expect(tool.annotations.readOnlyHint).toBe(true);
    const result = await tool.execute({});
    expect(JSON.parse(result.content[0].text)).toEqual(info);
    await expect(tool.execute({ action: 'delete' })).rejects.toThrow();
});

test('unsupported browsers or unavailable experimental APIs fail gracefully', () => {
    expect(() => runInNewContext(source, { navigator: {}, document })).not.toThrow();
    expect(() => runInNewContext(source, { navigator: { modelContext: {} }, document })).not.toThrow();
    expect(() => runInNewContext(source, { navigator: { modelContext: { registerTool: () => { throw new Error('Unavailable'); } } }, document })).not.toThrow();
});
