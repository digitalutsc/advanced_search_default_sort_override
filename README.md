# Advanced Search Default Sort Override

Adds a "Default sort only" checkbox to the sort criteria of a view (Views UI, in the sort's settings). A sort with
the checkbox on decides the order of the results only until the visitor decides it:

- **No search, no sort chosen:** the sort applies, in its place among the view's sorts.
- **A search** (the `a` parameter of Advanced Search is in the URL): the sort is removed, so the results come in the
  order of the other sorts (relevance, usually).
- **An exposed sort chosen without a search** (`sort_by` in the URL names one of the view's exposed sorts): the sort
  moves behind the other sorts. The chosen sort decides the order, and the default sort only orders rows the chosen
  sort leaves equal. Choosing "Relevance" without a search therefore still shows the default order.

Views on admin routes (the Views UI preview) are left alone.

This is the use case of FJT and ECN, whose search views are sorted by a specific field until someone searches.
