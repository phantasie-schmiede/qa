/** @type {import("prettier").Config} */
const config = {
    attributeGroups: ["$DEFAULT"],
    attributeSort: "ASC",
    bracketSameLine: true,
    htmlWhitespaceSensitivity: "ignore",
    overrides: [
        {
            files: ["*.json"],
            options: {
                tabWidth: 2
            }
        },
        {
            files: ["*.xml", "*.xlf"],
            options: {
                parser: "xml",
                xmlSortAttributesByKey: true,
                xmlWhitespaceSensitivity: "preserve"
            }
        }
    ],
    plugins: ["prettier-plugin-organize-attributes", "@prettier/plugin-xml"],
    singleAttributePerLine: true,
    tabWidth: 4,
};

export default config;
