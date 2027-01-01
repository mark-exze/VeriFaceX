// Rectangular minimum-cost assignment. Each detection gets a unique track or
// its own unmatched column; unlike greedy matching this preserves group size.
export function minimumCostAssignment(costs) {
    const rows = costs.length;
    if (!rows) return [];
    const columns = costs[0].length;
    const u = Array(rows + 1).fill(0);
    const v = Array(columns + 1).fill(0);
    const p = Array(columns + 1).fill(0);
    const way = Array(columns + 1).fill(0);
    for (let row = 1; row <= rows; row += 1) {
        p[0] = row;
        let column = 0;
        const minimum = Array(columns + 1).fill(Infinity);
        const used = Array(columns + 1).fill(false);
        do {
            used[column] = true;
            const currentRow = p[column];
            let delta = Infinity;
            let nextColumn = 0;
            for (let candidate = 1; candidate <= columns; candidate += 1) {
                if (used[candidate]) continue;
                const cost = costs[currentRow - 1][candidate - 1] - u[currentRow] - v[candidate];
                if (cost < minimum[candidate]) {
                    minimum[candidate] = cost;
                    way[candidate] = column;
                }
                if (minimum[candidate] < delta) {
                    delta = minimum[candidate];
                    nextColumn = candidate;
                }
            }
            for (let candidate = 0; candidate <= columns; candidate += 1) {
                if (used[candidate]) {
                    u[p[candidate]] += delta;
                    v[candidate] -= delta;
                } else minimum[candidate] -= delta;
            }
            column = nextColumn;
        } while (p[column] !== 0);
        do {
            const previous = way[column];
            p[column] = p[previous];
            column = previous;
        } while (column !== 0);
    }
    const assignment = Array(rows).fill(-1);
    for (let column = 1; column <= columns; column += 1) {
        if (p[column]) assignment[p[column] - 1] = column - 1;
    }
    return assignment;
}
