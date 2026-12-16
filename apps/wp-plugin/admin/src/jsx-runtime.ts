/** What JSX compiles to, on the React every supported WordPress has (see webpack.config.cjs). */
import { createElement, Fragment } from "react";
import type { ElementType, Key, ReactElement, ReactNode } from "react";

type Props = Record<string, unknown> & { children?: ReactNode | ReactNode[] };

const withKey = (props: Props, key?: Key) => (key === undefined ? props : { ...props, key });

export function jsx(type: ElementType, props: Props, key?: Key): ReactElement {
  return createElement(type, withKey(props, key));
}

/** Several fixed children: passed one by one, so that React does not ask for keys. */
export function jsxs(type: ElementType, { children, ...props }: Props, key?: Key): ReactElement {
  return createElement(type, withKey(props, key), ...(children as ReactNode[]));
}

export { Fragment };
