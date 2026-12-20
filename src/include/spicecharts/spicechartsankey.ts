/**
 * @module SpiceCharts
 */
import {SpiceChartSankeyFlowI, SpiceChartSankeyInputI, SpiceChartSankeyNodeI} from './interfaces/spicecharts.interfaces';

/**
 * the measures sankey charts are drawn with
 */
export const SPICE_CHART_SANKEY = {
    /**
     * the space around the chart
     */
    MARGIN: 8,
    /**
     * the width of a node bar
     */
    NODE_WIDTH: 14,
    /**
     * the space between two nodes of a column
     */
    NODE_GAP: 10,
    /**
     * the font size of the labels
     */
    FONT_SIZE: 11,
    /**
     * the width one character of a label or the tooltip takes
     */
    CHAR_WIDTH: 6,
    /**
     * the space between a node and its text
     */
    TEXT_GAP: 6,
    /**
     * the opacity of a flow
     */
    FLOW_OPACITY: 0.45,
    /**
     * the opacity of a hovered flow
     */
    HOVER_FLOW_OPACITY: 0.8,
    /**
     * the height of the tooltip
     */
    TOOLTIP_HEIGHT: 20
} as const;

/**
 * the geometry of a sankey chart: the nodes in columns by how many flows lead to them, and the flows between them as bands as wide as their value; the frontend component and the server renderer draw from it
 */
export class SpiceChartSankeyLayout {

    /**
     * the values computed so far, every one is computed once per layout
     */
    private cache = new Map<string, unknown>();

    /**
     * @param input what the chart is laid out from
     */
    constructor(private input: SpiceChartSankeyInputI) {
    }

    /**
     * the viewbox of the svg, mapping one unit of the coordinate system to one pixel
     */
    public get viewBox(): string {
        return this.memo('viewBox', () => `0 0 ${this.input.size.width} ${this.input.size.height}`);
    }

    /**
     * the flows with a value above zero between two different nodes
     */
    private get links(): {index: number, source: string, target: string, value: number}[] {
        return this.memo('links', () => this.input.links
            .map((link, index) => ({index, source: String(link.source ?? ''), target: String(link.target ?? ''), value: Math.max(Number(link.value) || 0, 0)}))
            .filter(link => link.value > 0 && link.source != link.target));
    }

    /**
     * the labels of the nodes in the order they first appear in the flows
     */
    private get labels(): string[] {
        return this.memo('labels', () => [...new Set(this.links.flatMap(link => [link.source, link.target]))]);
    }

    /**
     * the column of every node: one after the furthest column of the nodes flowing into it; a cycle stops growing after as many steps as there are nodes
     */
    private get columns(): Map<string, number> {
        return this.memo('columns', () => {
            const columns = new Map<string, number>(this.labels.map(label => [label, 0]));
            for (let step = 0; step < this.labels.length; step++) {
                let changed = false;
                this.links.forEach(link => {
                    const column = columns.get(link.source) + 1;
                    if (column > columns.get(link.target)) {
                        columns.set(link.target, column);
                        changed = true;
                    }
                });
                if (!changed) break;
            }

            return columns;
        });
    }

    /**
     * the number of columns
     */
    private get columnCount(): number {
        return this.memo('columnCount', () => Math.max(0, ...this.columns.values()) + 1);
    }

    /**
     * the total of every node, the larger of the sums of its incoming and its outgoing flows
     */
    private get totals(): Map<string, number> {
        return this.memo('totals', () => new Map(this.labels.map(label => {
            const incoming = this.links.filter(link => link.target == label).reduce((sum, link) => sum + link.value, 0);
            const outgoing = this.links.filter(link => link.source == label).reduce((sum, link) => sum + link.value, 0);

            return [label, Math.max(incoming, outgoing)];
        })));
    }


    /**
     * the texts written next to the nodes, in the order of the labels
     */
    private get nodeTexts(): string[] {
        return this.memo('nodeTexts', () => this.labels.map(label => {
            if (!this.input.showValues) return label;

            const total = this.totals.get(label);
            const value = this.input.shortValues
                ? this.input.formatter.formatShortValue(total, this.input.precision, this.input.currencyId)
                : this.input.formatter.formatValue(total, this.input.precision, this.input.currencyId);

            return `${label} (${value})`;
        }));
    }

    /**
     * the nodes as drawn, the columns spread over the width and every column scaled by the same factor, so a value takes the same height everywhere
     */
    public get nodes(): SpiceChartSankeyNodeI[] {
        return this.memo('nodes', () => {
            const c = SPICE_CHART_SANKEY;
            const left = c.MARGIN;
            const right = this.input.size.width - c.MARGIN - c.NODE_WIDTH;
            const columnCount = this.columnCount;
            const columnStep = columnCount > 1 ? (right - left) / (columnCount - 1) : 0;
            const height = Math.max(this.input.size.height - 2 * c.MARGIN, 0);

            const byColumn = Array.from({length: columnCount}, (unused, column) => this.labels.filter(label => this.columns.get(label) == column));
            const scale = Math.min(...byColumn.map(labels => {
                const total = labels.reduce((sum, label) => sum + this.totals.get(label), 0);
                return total > 0 ? Math.max(height - (labels.length - 1) * c.NODE_GAP, 0) / total : Infinity;
            }));
            const factor = isFinite(scale) ? scale : 0;
            const texts = this.nodeTexts;
            const textWidth = columnCount > 1 ? (columnStep - c.NODE_WIDTH) / 2 - c.TEXT_GAP : this.input.size.width - left - c.NODE_WIDTH - c.TEXT_GAP;

            return byColumn.flatMap((labels, column) => {
                const used = labels.reduce((sum, label) => sum + this.totals.get(label) * factor, 0) + (labels.length - 1) * c.NODE_GAP;
                let top = c.MARGIN + (height - used) / 2;
                const x = left + column * columnStep;

                return labels.map(label => {
                    const nodeHeight = this.totals.get(label) * factor;
                    const isLast = column == columnCount - 1 && columnCount > 1;
                    const node: SpiceChartSankeyNodeI = {
                        label,
                        column,
                        value: this.totals.get(label),
                        x,
                        y: top,
                        width: c.NODE_WIDTH,
                        height: nodeHeight,
                        color: this.nodeColor(label),
                        text: this.fitText(texts[this.labels.indexOf(label)], textWidth),
                        textX: isLast ? x - c.TEXT_GAP : x + c.NODE_WIDTH + c.TEXT_GAP,
                        textAnchor: isLast ? 'end' : 'start'
                    };
                    top += nodeHeight + c.NODE_GAP;

                    return node;
                });
            });
        });
    }

    /**
     * a text cut to the given width with an ellipsis, so it does not run into the texts of the next column
     * @param text
     * @param width
     */
    private fitText(text: string, width: number): string {
        const maxChars = Math.floor(width / SPICE_CHART_SANKEY.CHAR_WIDTH);
        if (text.length <= maxChars) return text;

        return maxChars > 1 ? `${text.slice(0, maxChars - 1)}…` : '';
    }

    /**
     * the flows as bands from the right edge of their source to the left edge of their target, stacked in each node in the order of the flows, growing with the progress of the animation
     */
    public get flows(): SpiceChartSankeyFlowI[] {
        return this.memo('flows', () => {
            const nodes = new Map(this.nodes.map(node => [node.label, node]));
            const outOffsets = new Map<string, number>();
            const inOffsets = new Map<string, number>();
            const progress = this.input.progress;

            return this.links.map(link => {
                const source = nodes.get(link.source);
                const target = nodes.get(link.target);
                const thickness = source.value > 0 ? link.value / source.value * source.height : 0;
                const targetThickness = target.value > 0 ? link.value / target.value * target.height : 0;
                const from = source.y + (outOffsets.get(link.source) ?? 0);
                const to = target.y + (inOffsets.get(link.target) ?? 0);
                outOffsets.set(link.source, (outOffsets.get(link.source) ?? 0) + thickness);
                inOffsets.set(link.target, (inOffsets.get(link.target) ?? 0) + targetThickness);

                const startX = source.x + source.width;
                const endX = startX + (target.x - startX) * progress;
                const middleX = (startX + endX) / 2;
                const path = `M ${this.n(startX)} ${this.n(from)} C ${this.n(middleX)} ${this.n(from)} ${this.n(middleX)} ${this.n(to)} ${this.n(endX)} ${this.n(to)} `
                    + `L ${this.n(endX)} ${this.n(to + targetThickness)} C ${this.n(middleX)} ${this.n(to + targetThickness)} ${this.n(middleX)} ${this.n(from + thickness)} ${this.n(startX)} ${this.n(from + thickness)} Z`;

                return {
                    index: link.index,
                    path,
                    color: source.color,
                    center: {x: middleX, y: (from + thickness / 2 + to + targetThickness / 2) / 2}
                };
            });
        });
    }

    /**
     * the color of a node by the position of its label
     * @param label
     */
    public nodeColor(label: string): string {
        const palette = this.input.palette;

        return palette[Math.max(this.labels.indexOf(label), 0) % palette.length];
    }



    /**
     * a coordinate with two decimals
     * @param value
     */
    private n(value: number): string {
        return value.toFixed(2);
    }

    /**
     * returns the value computed for the given key, computing it on first use
     * @param key
     * @param compute
     */
    private memo<T>(key: string, compute: () => T): T {
        if (!this.cache.has(key)) this.cache.set(key, compute());

        return this.cache.get(key) as T;
    }
}
